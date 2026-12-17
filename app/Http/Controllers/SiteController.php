<?php

namespace App\Http\Controllers;

use App\Models\Leader;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Mini App sahifasi va rahbar rasmlari. */
class SiteController extends Controller
{
    public function index(): Response
    {
        $html = file_get_contents(resource_path('webapp/index.html'));
        $inject = '<script>window.BOT_USERNAME='.json_encode(config('murojaat.bot_username')).';</script>';
        $html = preg_replace('/<script>/', $inject.'<script>', $html, 1);
        return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8', 'Cache-Control' => 'no-cache']);
    }

    public function card(string $name): BinaryFileResponse
    {
        $path = Leader::cardPath($name);
        abort_unless($path, 404);
        return response()->file($path, ['Cache-Control' => 'no-cache']);
    }
}
