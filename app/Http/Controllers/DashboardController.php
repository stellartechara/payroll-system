<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

final class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        $menu = collect(config('modules.items'))
            ->filter(fn (array $item) => $user->hasAnyRole($item['roles']))
            ->map(fn (array $item, string $slug) => [
                'title' => $item['title'],
                'url' => route($item['route'] ?? "modules.{$slug}"),
            ])
            ->values();

        return view('dashboard', ['menu' => $menu]);
    }
}
