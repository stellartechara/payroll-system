<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Halaman sementara untuk modul yang belum dibangun. Akan diganti controller asli per modul. */
final class ModulePlaceholderController extends Controller
{
    public function __invoke(string $slug): View
    {
        return view('modules.placeholder', ['title' => config("modules.items.{$slug}.title")]);
    }
}
