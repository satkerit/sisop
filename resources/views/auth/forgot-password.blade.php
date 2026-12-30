@extends('layouts.guest', ['title' => 'Lupa Password - Sistem Manajemen SOP', 'heading' => 'Lupa Password'])

@section('content')
    <p class="mb-4 text-sm text-slate-600">Masukkan email akun Anda. Kami akan mengirimkan tautan untuk mengatur ulang password.</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email" class="mb-1 block text-sm font-medium text-slate-700">Email</label>
            <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                   class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm shadow-sm focus:border-blue-500 focus:outline-none focus:ring-2 focus:ring-blue-200">
        </div>

        <button type="submit" class="w-full rounded-lg bg-blue-700 px-4 py-2.5 text-sm font-semibold text-white shadow-sm hover:bg-blue-800">
            Kirim Tautan Reset
        </button>

        <p class="text-center text-sm">
            <a href="{{ route('login') }}" class="font-medium text-blue-700 hover:underline">Kembali ke halaman masuk</a>
        </p>
    </form>
@endsection
