@extends('layouts.app')

@section('title', 'Dasbor')

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">Dasbor</h1>
    <p class="mt-1 text-slate-600">Menu di bawah sesuai dengan peran akun Anda.</p>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($menu as $item)
            <a href="{{ $item['url'] }}"
               class="rounded-lg border border-slate-200 bg-white p-4 shadow-sm hover:border-slate-400">
                <span class="font-medium text-slate-900">{{ $item['title'] }}</span>
            </a>
        @empty
            <p class="text-slate-500">Akun Anda belum memiliki peran. Hubungi administrator.</p>
        @endforelse
    </div>
@endsection
