<?php

namespace App\Services;

use App\Models\Leader;

/** Adminlar rahbar ma'lumotlarini (ism, lavozim, rasm) o'zgartiradi — bot buyruqlari va Mini App shu yerdan foydalanadi. */
class LeaderAdmin
{
    private function find(string $id): Leader
    {
        $l = Leader::find($id);
        if (! $l || $id === 'test') {
            throw new EditError('leader');
        }
        return $l;
    }

    private function clean(mixed $v, string $what): string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));
        if (mb_strlen($v) < 2 || mb_strlen($v) > 200) {
            throw new EditError($what);
        }
        return $v;
    }

    /** @param array<string,string>|null $name  ['uz'=>..] @param array<string,string>|null $post */
    public function updateTexts(string $id, ?array $name = null, ?array $post = null): Leader
    {
        $l = $this->find($id);
        $cols = [];
        foreach (['name' => $name, 'post' => $post] as $key => $arr) {
            foreach ((array) $arr as $lang => $v) {
                if (in_array($lang, ['uz', 'ru', 'en'], true) && $v !== null && trim((string) $v) !== '') {
                    $cols["{$key}_{$lang}"] = $this->clean($v, "{$key}_{$lang}");
                    if ($key === 'post') {
                        $cols["short_{$lang}"] = $cols["post_{$lang}"];   // tugmadagi qisqa nom ham yangilanadi
                    }
                }
            }
        }
        if ($cols) {
            $l->update($cols);
        }
        return $l->fresh();
    }

    /** Yangi rasm: tekshiradi, 4:5 JPEG ga keltiradi, storage/app/photos ga yozadi. Yangi fayl nomini qaytaradi. */
    public function setPhoto(string $id, string $data): string
    {
        if (strlen($data) > config('murojaat.max_photo')) throw new EditError('too_big');
        if (! Imaging::sniff($data)) throw new EditError('format');
        $l = $this->find($id);
        try {
            $jpg = Imaging::normalize($data);
        } catch (\Throwable $e) {
            throw new EditError('format');
        }
        $dir = storage_path('app/photos');
        if (! is_dir($dir)) mkdir($dir, 0775, true);
        $name = "{$id}-".time().'.jpg';
        file_put_contents("$dir/$name", $jpg);
        $old = $l->card;
        $l->update(['card' => $name]);
        if ($old !== $name && is_file("$dir/$old")) {
            @unlink("$dir/$old");
        }
        return $name;
    }
}
