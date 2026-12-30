<x-layouts.guest title="Sign in">
    <div class="flex flex-col gap-6">
        <div class="flex flex-col items-center gap-3 text-center">
            <span class="flex size-12 items-center justify-center rounded-xl bg-sidebar text-white"><x-icon name="factory" size="size-6" /></span>
            <div class="flex flex-col gap-1">
                <h1 class="text-2xl font-semibold">Sign in</h1>
                <p class="text-sm text-muted">Production and Quality Management System</p>
            </div>
        </div>
        <x-panel>
            <form method="POST" action="{{ route('login.store') }}" class="flex flex-col gap-4 p-6">
                @csrf
                <x-form-field label="Email" name="email">
                    <input class="field" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" @error('email') aria-invalid="true" @enderror>
                </x-form-field>
                <x-form-field label="Password" name="password">
                    <input class="field" id="password" type="password" name="password" required autocomplete="current-password">
                </x-form-field>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="remember" value="1" class="size-4 accent-accent"> Keep me signed in
                </label>
                <button class="btn btn-primary">Sign in</button>
            </form>
        </x-panel>
    </div>
</x-layouts.guest>
