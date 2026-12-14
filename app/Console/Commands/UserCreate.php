<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

/**
 * The only way to create an account: public registration is closed.
 * The password is prompted, never taken as an argument, so it stays out of the shell history.
 */
#[Signature('user:create')]
#[Description('Create a user account (public registration is closed)')]
class UserCreate extends Command
{
    public function handle(CreateNewUser $createNewUser): int
    {
        try {
            $user = $createNewUser->create([
                'name' => (string) $this->ask('Name'),
                'email' => mb_strtolower((string) $this->ask('E-mail')),
                'password' => (string) $this->secret('Password'),
                'password_confirmation' => (string) $this->secret('Confirm password'),
            ]);
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $this->info("User {$user->email} created with ID {$user->id}.");
        $this->line("To let this user manage the WhatsApp connection, set PULSE_WPP_OWNER_ID={$user->id}.");

        return self::SUCCESS;
    }
}
