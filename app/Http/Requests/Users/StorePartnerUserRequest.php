<?php

namespace App\Http\Requests\Users;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class StorePartnerUserRequest extends FormRequest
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
        return [
            'account_kind' => ['required', Rule::in(['PARTNER', 'PRIMARY_USER'])],
            'nom' => ['required', 'string', 'max:255'],
            'prenom' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:255', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:255', 'unique:users,email'],
            'ville' => ['nullable', 'string', 'max:255'],
            'quartier' => ['nullable', 'string', 'max:255'],
            'type_partner' => [
                Rule::requiredIf(fn () => $this->input('account_kind') === 'PARTNER'),
                'nullable',
                Rule::in([User::PARTNER_TYPE_SIMPLE, User::PARTNER_TYPE_LEASE]),
            ],
            'photo' => ['nullable', 'image', 'mimes:jpeg,png,jpg,gif,webp', 'max:8048'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    public function messages(): array
    {
        return [
            'account_kind.required' => 'Le type de compte est obligatoire.',
            'account_kind.in' => 'Le type de compte sélectionné est invalide.',
            'nom.required' => 'Le nom est obligatoire.',
            'phone.required' => 'Le téléphone est obligatoire.',
            'phone.unique' => 'Ce téléphone est déjà utilisé.',
            'email.email' => 'L’adresse email n’est pas valide.',
            'email.unique' => 'Cette adresse email est déjà utilisée.',
            'type_partner.required' => 'Le type de partenaire est obligatoire.',
            'type_partner.in' => 'Le type de partenaire est invalide.',
            'password.required' => 'Le mot de passe est obligatoire.',
            'password.confirmed' => 'La confirmation du mot de passe ne correspond pas.',
        ];
    }
}
