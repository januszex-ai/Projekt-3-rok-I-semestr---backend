<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            /** Keep the user signed in after the browser session ends (sets the remember-me cookie). */
            'remember' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * The user matching the credentials, or a 422 on the `email` field.
     * Accounts without a password (Google sign-in, B030) never match.
     *
     * @throws ValidationException
     */
    public function credentialsUser(): User
    {
        $user = User::query()->where('email', $this->string('email')->toString())->first();

        if ($user === null || $user->password === null || ! Hash::check($this->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        return $user;
    }
}
