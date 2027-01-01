<x-layouts.guest title="Sign in">
    <div class="flex flex-col gap-6">
        <x-auth-heading title="Sign in" />
        <x-panel>
            <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 p-6">
                @csrf
                <x-form-field label="Email or employee ID" name="email">
                    <input class="field" id="email" type="text" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @error('email') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Password" name="password">
                    <x-password-input name="password" autocomplete="current-password" />
                </x-form-field>
                <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="remember" value="1" class="size-4 accent-accent"> Keep me signed in
                    </label>
                    <a href="{{ route('password.request') }}" class="font-medium text-accent hover:underline">Forgot password?</a>
                </div>
                <button class="btn btn-primary">Sign in</button>
            </form>
        </x-panel>
        @if (\App\Http\Middleware\EnsureDemoMode::isOn())
            @include('demo.partials.accounts')
        @endif
        <p class="text-center text-sm text-muted">New employee? <a href="{{ route('register') }}" class="font-medium text-accent hover:underline">Create an account</a></p>
    </div>
</x-layouts.guest>
