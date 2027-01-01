<x-layouts.guest title="Forgot password">
    <x-auth-heading title="Forgot password" />
    <x-panel>
        <form method="POST" action="{{ route('password.email') }}" class="flex flex-col gap-4 p-6">
            @csrf
            <p class="text-sm text-muted">Enter the email address of your account to receive a link for a new password.</p>
            <x-form-field label="Email address" name="email">
                <input class="field" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="email" @error('email') aria-invalid="true" @enderror>
            </x-form-field>
            <button class="btn btn-primary">Send link</button>
        </form>
    </x-panel>
    <p class="text-center text-sm"><a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Back to sign in</a></p>
</x-layouts.guest>
