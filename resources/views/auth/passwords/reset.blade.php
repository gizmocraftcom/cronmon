@extends('layouts.app')

@section('content')
    <div class="flex">
        <div class="flex-1"></div>
        <div class="flex-1">
            <h2 class="title text-2xl">Reset Password</h2>
            <form method="POST" action="{{ url('/password/reset') }}">
                {{ csrf_field() }}
                <input type="hidden" name="token" value="{{ $token }}">
                <label>E-Mail Address</label>
                <p class="mb-2">
                    <input type="email" class="input" name="email" value="{{ $email ?? old('email') }}" required autofocus>
                </p>
                <label>New Password</label>
                <p class="mb-2">
                    <input class="input" type="password" name="password" id="password" required>
                </p>
                <label>Confirm New Password</label>
                <p class="mb-2">
                    <input class="input" id="password-confirm" type="password" name="password_confirmation" required>
                </p>
                <p class="mb-2">
                    <button type="submit" class="button">Reset Password</button>
                </p>
            </form>
        </div>
        <div class="flex-1"></div>
    </div>
@endsection
