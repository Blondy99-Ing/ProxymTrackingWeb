<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePartnerUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'account_kind' => strtoupper(trim((string) $this->input('account_kind', 'PARTNER'))),
            'type_partner' => $this->input('account_kind') === 'PRIMARY_USER'
                ? null
                : strtoupper(trim((string) $this->input('type_partner', User::PARTNER_TYPE_SIMPLE))),
            'email' => $this->filled('email') ? strtolower(trim((string) $this->input('email'))) : null,
            'phone' => trim((string) $this->input('phone')),
        ]);
    }

    public function rules(): array
    {
        $userId = $this->route('trackingUser')?->id;

        return [
            'account_kind' => ['required', Rule::in(['PARTNER', 'PRIMARY_USER'])],
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255', Rule::unique('users', 'phone')->ignore($userId)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($userId)],
            'ville' => ['nullable', 'string', 'max:255'],
            'quartier' => ['nullable', 'string', 'max:255'],
            'type_partner' => [
                Rule::requiredIf(fn () => $this->input('account_kind') === 'PARTNER'),
                'nullable',
                Rule::in([User::PARTNER_TYPE_SIMPLE, User::PARTNER_TYPE_LEASE]),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:8048'],
        ];
    }
}
