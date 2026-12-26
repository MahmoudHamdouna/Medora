<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class InitializeAdmin extends Command
{
    protected $signature = 'medora:init-admin';

    protected $description = 'Create the first platform administrator on a new installation';

    public function handle(): int
    {
        if (User::where('role', Role::ADMIN)->exists()) {
            $this->error('An administrator already exists. Manage accounts in the admin panel.');

            return self::FAILURE;
        }

        $data = [
            'name' => $this->ask('Name'),
            'email' => $this->ask('Email'),
            'gender' => $this->choice('Gender', ['female', 'male']),
            'password' => $this->secret('Password'),
            'password_confirmation' => $this->secret('Confirm password'),
        ];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'gender' => ['required', Rule::in(['female', 'male'])],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create($validator->validated() + ['role' => Role::ADMIN]);
        $this->info('Administrator created. Sign in at /admin/login.');

        return self::SUCCESS;
    }
}
