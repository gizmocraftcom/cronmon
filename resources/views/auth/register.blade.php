@extends('layouts.app')
@section('content')
    <div class="flex items-center justify-center">
        <div class="shadow p-8 bg-white w-1/2">
            <form method="POST" action="{{ url('/register') }}">
                {{ csrf_field() }}
                <div class="mb-2">
                    <label for="name" class="label">Name</label>
                    <input id="name" type="text" class="input" name="name" value="{{ old('name') }}" required autofocus>
                    @if ($errors->has('name'))
                        <span class="text-red-600 text-sm">
                            <strong>{{ $errors->first('name') }}</strong>
                        </span>
                    @endif
                </div>
                <div class="mb-2">
                    <label for="email" class="label">E-Mail Address</label>
                    <input id="email" type="email" class="input" name="email" value="{{ old('email') }}" required>
                    @if ($errors->has('email'))
                        <span class="text-red-600 text-sm">
                            <strong>{{ $errors->first('email') }}</strong>
                        </span>
                    @endif
                </div>
                <div class="mb-2">
                    <label for="password" class="label">Password</label>
                    <input id="password" type="password" class="input" name="password" required>
                    @if ($errors->has('password'))
                        <span class="text-red-600 text-sm">
                            <strong>{{ $errors->first('password') }}</strong>
                        </span>
                    @endif
                </div>
                <div class="mb-8">
                    <label for="password-confirm" class="label">Confirm Password</label>
                    <input id="password-confirm" type="password" class="input" name="password_confirmation" required>
                </div>
                <div class="flex items-center justify-between">
                    <button type="submit" class="bg-orange-500 hover:bg-orange-600 focus:bg-orange-600 text-white font-bold py-2 px-4 rounded">
                        Register
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
