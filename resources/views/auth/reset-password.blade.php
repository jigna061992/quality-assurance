<x-layouts.guest title="Choose a new password">
    <x-auth-heading title="Choose a new password" />
    <x-panel>
        <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-4 p-6">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-form-field label="Email address" name="email">
                <input class="field" id="email" type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="email" @error('email') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="New password" name="password" hint="At least 8 characters, with letters and numbers.">
                <x-password-input name="password" />
            </x-form-field>
            <x-form-field label="Confirm password" name="password_confirmation">
                <x-password-input name="password_confirmation" />
            </x-form-field>
            <button class="btn btn-primary">Save password</button>
        </form>
    </x-panel>
</x-layouts.guest>
