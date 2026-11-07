<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PositionRequest;
use App\Models\Position;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

final class PositionController extends Controller
{
    public function index(): View
    {
        return view('positions.index', [
            'positions' => Position::withCount('employees')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('positions.form', ['position' => new Position()]);
    }

    public function store(PositionRequest $request): RedirectResponse
    {
        $position = Position::create($request->validated());

        return redirect()->route('positions.index')->with('status', "Jabatan {$position->name} ditambahkan.");
    }

    public function edit(Position $position): View
    {
        return view('positions.form', ['position' => $position]);
    }

    public function update(PositionRequest $request, Position $position): RedirectResponse
    {
        $position->update($request->validated());

        return redirect()->route('positions.index')->with('status', "Jabatan {$position->name} diperbarui.");
    }

    public function destroy(Position $position): RedirectResponse
    {
        if ($position->employees()->withTrashed()->exists()) {
            return back()->with('error', 'Jabatan masih dipakai karyawan dan tidak dapat dihapus.');
        }

        $position->delete();

        return redirect()->route('positions.index')->with('status', "Jabatan {$position->name} dihapus.");
    }
}
