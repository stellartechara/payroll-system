@extends('layouts.app')

@section('title', $title)

@section('content')
    <h1 class="text-2xl font-semibold text-slate-900">{{ $title }}</h1>
    <p class="mt-2 text-slate-600">Modul ini sedang dibangun.</p>
    <a href="{{ route('dashboard') }}" class="mt-4 inline-block text-sm text-slate-700 underline">Kembali ke dasbor</a>
@endsection
