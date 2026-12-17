<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Survey;
use App\Models\SurveyQuestion;
use App\Services\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** So'rovnoma konstruktori va natijalar (faqat admin). Javoblar umumlashtirilgan; shaxs faqat sabab bilan ochiladi (audit). */
class PanelSurveyController extends Controller
{
    private const LANGS = ['uz', 'oz', 'ru', 'en'];
    private const REVEAL_MIN = 30;

    private static function revealed(Survey $s): bool
    {
        return (int) session("sreveal.{$s->id}", 0) > time();
    }

    private function langs(Request $r, string $key, bool $required = true): array
    {
        $out = [];
        foreach (self::LANGS as $l) {
            $out[$l] = trim((string) $r->input("$key.$l"));
        }
        if ($required && $out['uz'] === '') {
            abort(422, 'O‘zbekcha matn majburiy.');
        }
        return array_filter($out, fn ($v) => $v !== '');
    }

    public function index(): View
    {
        return view('panel.surveys', ['surveys' => Survey::withCount(['questions', 'responses'])->orderBy('id')->get()]);
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $r->validate(['audience' => ['required', 'in:'.implode(',', Survey::AUDIENCES)], 'title.uz' => ['required', 'string', 'max:200']]);
        $s = Survey::create(['audience' => $d['audience'], 'title' => $this->langs($r, 'title'), 'anonymous' => false, 'active' => false]);
        AuditLog::log('survey.create', $r->user(), null, ['survey' => $s->id]);
        return redirect()->route('panel.surveys.show', $s)->with('ok', 'So‘rovnoma yaratildi. Savollarni qo‘shing va faollashtiring.');
    }

    public function show(Request $r, Survey $survey): View
    {
        $survey->load('questions');
        $rs = $survey->responses()->orderByDesc('id')->get();
        $stats = [];
        foreach ($survey->questions as $q) {
            $count = array_fill(0, count($q->options), 0);
            $other = [];
            $answered = 0;
            foreach ($rs as $x) {
                $a = $x->answers[$q->id] ?? null;
                if (! $a) {
                    continue;
                }
                $answered++;
                foreach ($a['opts'] ?? [] as $i) {
                    if (isset($count[$i])) {
                        $count[$i]++;
                    }
                }
                if (isset($a['other'])) {
                    $other[] = $a['other'];
                }
            }
            $stats[$q->id] = ['count' => $count, 'other' => $other, 'answered' => $answered];
        }
        return view('panel.survey', ['s' => $survey, 'rs' => $rs, 'stats' => $stats, 'revealed' => self::revealed($survey), 'langs' => self::LANGS]);
    }

    public function update(Request $r, Survey $survey): RedirectResponse
    {
        $r->validate(['title.uz' => ['required', 'string', 'max:200']]);
        $survey->update(['title' => $this->langs($r, 'title'), 'anonymous' => $r->boolean('anonymous'), 'active' => $r->boolean('active')]);
        AuditLog::log('survey.update', $r->user(), null, ['survey' => $survey->id, 'anonymous' => $survey->anonymous, 'active' => $survey->active]);
        return back()->with('ok', 'Saqlandi.');
    }

    public function destroy(Request $r, Survey $survey): RedirectResponse
    {
        if ($survey->responses()->exists()) {
            return back()->withErrors(['x' => 'Javoblar bor: so‘rovnomani o‘chirib bo‘lmaydi. Uni nofaol qiling.']);
        }
        $survey->delete();
        AuditLog::log('survey.delete', $r->user(), null, ['survey' => $survey->id]);
        return redirect()->route('panel.surveys');
    }

    /** Variantlar: o'zbekcha ro'yxat asosiy; boshqa tillar shu tartibda qatorma-qator */
    private function options(Request $r): array
    {
        $lines = [];
        foreach (self::LANGS as $l) {
            $all = array_map('trim', preg_split('/\R/u', (string) $r->input("options.$l")));
            $lines[$l] = $l === 'uz' ? array_values(array_filter($all, fn ($x) => $x !== '')) : $all;   // tarjimada bo'sh qator — shu variant tarjimasiz
        }
        $opts = [];
        foreach ($lines['uz'] as $i => $uz) {
            $o = ['uz' => $uz];
            foreach (['oz', 'ru', 'en'] as $l) {
                if (isset($lines[$l][$i]) && $lines[$l][$i] !== '') {
                    $o[$l] = $lines[$l][$i];
                }
            }
            $opts[] = $o;
        }
        return $opts;
    }

    private function questionData(Request $r): array
    {
        $r->validate(['type' => ['required', 'in:single,multi'], 'text.uz' => ['required', 'string', 'max:500'], 'options.uz' => ['required', 'string', 'max:5000']]);
        $opts = $this->options($r);
        if (count($opts) < 2 || count($opts) > 20) {
            abort(422, 'Kamida 2 ta, ko‘pi bilan 20 ta variant (har biri yangi qatorda).');
        }
        return ['type' => $r->input('type'), 'text' => $this->langs($r, 'text'), 'options' => $opts, 'other' => $r->boolean('other')];
    }

    public function addQuestion(Request $r, Survey $survey): RedirectResponse
    {
        $d = $this->questionData($r);
        $q = $survey->questions()->create($d + ['position' => (int) $survey->questions()->max('position') + 1]);
        AuditLog::log('survey.question.add', $r->user(), null, ['survey' => $survey->id, 'question' => $q->id]);
        return back()->with('ok', 'Savol qo‘shildi.');
    }

    public function updateQuestion(Request $r, Survey $survey, SurveyQuestion $question): RedirectResponse
    {
        abort_unless($question->survey_id === $survey->id, 404);
        $d = $this->questionData($r);
        if ($survey->responses()->exists()) {
            // javoblar bor: variantlar tartibi/soni o'zgarmasligi shart (aks holda natijalar buziladi); tarjimalar o'zgartirilishi mumkin
            $old = array_map(fn ($o) => $o['uz'] ?? '', $question->options);
            $new = array_map(fn ($o) => $o['uz'], $d['options']);
            if ($old !== $new || $d['type'] !== $question->type) {
                return back()->withErrors(['x' => 'Javoblar bor: savol turi va o‘zbekcha variantlarni o‘zgartirib bo‘lmaydi (faqat tarjima va savol matni). Yangi savol qo‘shing.']);
            }
        }
        if ($r->filled('position')) {
            $d['position'] = max(0, (int) $r->input('position'));
        }
        $question->update($d);
        AuditLog::log('survey.question.update', $r->user(), null, ['survey' => $survey->id, 'question' => $question->id]);
        return back()->with('ok', 'Savol saqlandi.');
    }

    public function deleteQuestion(Request $r, Survey $survey, SurveyQuestion $question): RedirectResponse
    {
        abort_unless($question->survey_id === $survey->id, 404);
        if ($survey->responses()->exists()) {
            return back()->withErrors(['x' => 'Javoblar bor: savolni o‘chirib bo‘lmaydi.']);
        }
        $question->delete();
        AuditLog::log('survey.question.delete', $r->user(), null, ['survey' => $survey->id, 'question' => $question->id]);
        return back()->with('ok', 'Savol o‘chirildi.');
    }

    public function reveal(Request $r, Survey $survey): RedirectResponse
    {
        $d = $r->validate(['reason' => ['required', 'string', 'min:8', 'max:300']]);
        session(["sreveal.{$survey->id}" => time() + self::REVEAL_MIN * 60]);
        AuditLog::log('survey.reveal', $r->user(), null, ['survey' => $survey->id, 'reason' => $d['reason']]);
        return back();
    }

    /** CSV: shaxs ustunlari faqat «ochish» (sabab) bajarilgan bo'lsa */
    public function export(Request $r, Survey $survey): StreamedResponse
    {
        $survey->load('questions');
        $show = self::revealed($survey);
        AuditLog::log('survey.export', $r->user(), null, ['survey' => $survey->id, 'identity' => $show]);
        $rows = $survey->responses()->orderBy('id')->get();
        return response()->streamDownload(function () use ($survey, $rows, $show) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            fputcsv($o, array_merge(['#', 'Sana', 'Til'], $show ? ['F.I.Sh.', 'Telefon'] : [], $survey->questions->map(fn ($q) => $q->textIn('uz'))->all()));
            foreach ($rows as $x) {
                $line = [$x->id, $x->created_at?->format('Y-m-d H:i'), $x->lang];
                if ($show) {
                    array_push($line, $x->name, $x->phone);
                }
                foreach ($survey->questions as $q) {
                    $a = $x->answers[$q->id] ?? ['opts' => []];
                    $parts = array_map(fn ($i) => $q->optionIn($i, 'uz'), $a['opts'] ?? []);
                    if (isset($a['other'])) {
                        $parts[] = 'Boshqa: '.$a['other'];
                    }
                    $line[] = implode('; ', $parts);
                }
                fputcsv($o, $line);
            }
            fclose($o);
        }, "sorovnoma-{$survey->id}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
