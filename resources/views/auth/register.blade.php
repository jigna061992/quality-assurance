<x-layouts.guest title="Create an account">
    <x-auth-heading title="Create an account" />
    <x-panel>
        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-4 p-6">
            @csrf
            <x-form-field label="Full name" name="name">
                <input class="field" id="name" name="name" value="{{ old('name') }}" maxlength="255" required autofocus autocomplete="name" @error('name') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Employee ID" name="employee_id" hint="For example EMP001. You can sign in with it.">
                <input class="field" id="employee_id" name="employee_id" value="{{ old('employee_id') }}" maxlength="50" required autocomplete="off" @error('employee_id') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Email address" name="email">
                <input class="field" id="email" type="email" name="email" value="{{ old('email') }}" maxlength="255" required autocomplete="email" @error('email') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Industry" name="industry_template_id" hint="The administrator of this industry approves your account. You can work in one industry only.">
                <select class="field" id="industry_template_id" name="industry_template_id" required @error('industry_template_id') aria-invalid="true" @enderror>
                    <option value="">Select your industry</option>
                    @foreach ($industries as $industry)
                        <option value="{{ $industry->id }}" @selected(old('industry_template_id') == $industry->id)>{{ $industry->name }}</option>
                    @endforeach
                </select>
            </x-form-field>
            <x-form-field label="Phone number" name="phone">
                <input class="field" id="phone" type="tel" name="phone" value="{{ old('phone') }}" maxlength="20" required autocomplete="tel" @error('phone') aria-invalid="true" @enderror>
            </x-form-field>
            <x-form-field label="Password" name="password" hint="At least 8 characters, with letters and numbers.">
                <x-password-input name="password" />
            </x-form-field>
            <x-form-field label="Confirm password" name="password_confirmation">
                <x-password-input name="password_confirmation" />
            </x-form-field>
            <button class="btn btn-primary">Register</button>
        </form>
    </x-panel>
    <p class="text-center text-sm text-muted">Already registered? <a href="{{ route('login') }}" class="font-medium text-accent hover:underline">Sign in</a></p>
</x-layouts.guest>
