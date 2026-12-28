<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * Registration is checked again in the transaction that saves the account, because someone else may have claimed a new install since the
     * first check. Only one such transaction runs at a time, because of SQLite's `transaction_mode` in config/database.php.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->ensureRegistrationIsOpen();

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        // The password is hashed here, before the transaction, because hashing is slow and would keep everyone else waiting to save.
        $user = new User([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
        ]);

        DB::transaction(function () use ($user): void {
            $this->ensureRegistrationIsOpen();

            $user->save();
        });

        return $user;
    }

    /**
     * Refuse the sign-up unless public registration is open.
     */
    private function ensureRegistrationIsOpen(): void
    {
        abort_unless(User::registrationIsOpen(), 403, 'Registration is by invitation only.');
    }
}
