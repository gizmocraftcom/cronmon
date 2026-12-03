@extends('layouts.app')

<!-- Main Content -->
@section('content')
    <div class="flex">
        <div class="flex-1"></div>
        <div class="flex-1">
            <h2 class="title text-2xl">Reset Password</h2>
            <form method="POST" action="{{ url('/password/email') }}">
                {{ csrf_field() }}
                <label>E-Mail Address</label>
                <p class="mb-2">
                    <input name="email" type="email" class="input" value="{{ old('email') }}" required>
                </p>
                <p class="mb-2">
                    <button type="submit" class="button">
                        Send Password Reset Link
                    </button>
                </p>
            </form>
        </div>
        <div class="flex-1"></div>
    </div>
@endsection
