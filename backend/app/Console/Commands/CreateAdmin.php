<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Creates (or promotes) the client administrator without ever handling a
 * password: the account gets a random one nobody knows, and the existing
 * reset-password email lets the admin choose her own.
 */
class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email : Admin email address} {name : Full name (used only when the account is created)}';

    protected $description = 'Create or promote an administrator and email her a link to choose her password';

    public function handle(): int
    {
        $email = Str::lower(trim($this->argument('email')));
        $name = trim($this->argument('name'));

        $validator = Validator::make(compact('email', 'name'), [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
        ]);
        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::FAILURE;
        }

        $user = User::where('email', $email)->first();

        if ($user) {
            // Existing account keeps its password and name: only the role changes.
            $user->forceFill(['role' => 'admin', 'email_verified_at' => $user->email_verified_at ?? now()])->save();
            $this->info("Existing account {$email} is now an administrator.");
        } else {
            $user = User::forceCreate([
                'name' => $name,
                'email' => $email,
                'password' => Str::random(64),
                'role' => 'admin',
                'email_verified_at' => now(),
            ]);
            $this->info("Administrator {$email} created.");
        }

        $status = Password::sendResetLink(['email' => $email]);
        if ($status === Password::RESET_THROTTLED) {
            $this->warn('A reset email was already sent a moment ago: she can use that one.');

            return self::SUCCESS;
        }
        if ($status !== Password::RESET_LINK_SENT) {
            $this->warn('Reset email not sent ('.__($status).').');

            return self::FAILURE;
        }

        $this->info('Email sent: she chooses her password with the link it contains.');

        return self::SUCCESS;
    }
}
