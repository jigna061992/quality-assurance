<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\ApprovalStatus;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\IndustryTemplate;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

/**
 * Makes the first administrator, because registration never can. Needs access to the server.
 */
#[Signature('user:create-admin {industry=engineering : engineering, food, pharma, plastic or textile}')]
#[Description('Create the administrator of an industry')]
class CreateAdministrator extends Command
{
    public function handle(): int
    {
        $industry = IndustryTemplate::where('slug', $this->argument('industry'))->first();

        if ($industry === null) {
            $this->error('Unknown industry. Choose from: '.IndustryTemplate::orderBy('id')->pluck('slug')->join(', ').'.');

            return self::FAILURE;
        }

        $role = Role::where('name', User::ADMINISTRATOR)->where('industry_template_id', $industry->id)->first();

        if ($role === null) {
            $this->error('The Administrator role does not exist. Run: php artisan db:seed --class=RolePermissionSeeder');

            return self::FAILURE;
        }

        $request = new RegisterRequest;
        $validator = Validator::make(RegisterRequest::normalize([
            'name' => $this->ask('Full name'),
            'employee_id' => $this->ask('Employee ID'),
            'email' => $this->ask('Email address'),
            'phone' => $this->ask('Phone number'),
            'industry_template_id' => $industry->id,
            'password' => $this->secret('Password (at least 8 characters, with letters and numbers)'),
            'password_confirmation' => $this->secret('Password again'),
        ]), $request->rules(), $request->messages(), $request->attributes());

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($validator, $role, $industry): void {
            $user = new User($validator->validated());
            $user->forceFill(['industry_template_id' => $industry->id, 'approval_status' => ApprovalStatus::Approved, 'account_status' => AccountStatus::Active, 'approved_at' => now()])->save();
            $user->assignRole($role);
        });
        $this->info("The administrator of {$industry->name} was created. Sign in with the email address or employee ID.");

        return self::SUCCESS;
    }
}
