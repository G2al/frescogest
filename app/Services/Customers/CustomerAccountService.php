<?php

namespace App\Services\Customers;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * A differenza del partner, non ogni cliente ha (o deve avere) un accesso
 * all'area online: i campi "account_*" sono facoltativi. Se non viene indicata
 * un'email di accesso, il cliente resta semplicemente senza login, come oggi.
 */
class CustomerAccountService
{
    public function sync(Customer $customer, array $data): Customer
    {
        return DB::transaction(function () use ($customer, $data): Customer {
            $email = isset($data['account_email']) && filled($data['account_email'])
                ? mb_strtolower(trim($data['account_email']))
                : null;
            $password = filled($data['account_password'] ?? null) ? $data['account_password'] : null;
            $active = (bool) ($data['account_active'] ?? true);
            unset($data['account_email'], $data['account_password'], $data['account_active']);

            $customer->fill($data);

            if ($email === null) {
                $customer->save();

                return $customer;
            }

            $this->validateAccount($email, $password, $customer);

            if ($customer->user_id) {
                $update = ['email' => $email, 'active' => $active];

                if ($password !== null) {
                    $update['password'] = $password;
                }

                $customer->user()->update($update);
            } else {
                $user = User::create([
                    'name' => $customer->display_name,
                    'email' => $email,
                    'password' => $password,
                    'active' => $active,
                    'can_access_panel' => false,
                    'panel_role' => 'customer',
                ]);
                $customer->user_id = $user->getKey();
            }

            $customer->save();

            return $customer->refresh();
        });
    }

    private function validateAccount(string $email, ?string $password, Customer $customer): void
    {
        Validator::make(
            ['email' => $email, 'password' => $password],
            [
                'email' => [
                    'required',
                    'email',
                    'max:255',
                    Rule::unique('users', 'email')->ignore($customer->user_id),
                ],
                'password' => [
                    Rule::requiredIf(! $customer->user_id),
                    'nullable',
                    'string',
                    'min:8',
                ],
            ],
            [
                'email.unique' => 'Questo indirizzo email è già utilizzato per un altro accesso.',
                'password.required' => 'Imposta una password per l’accesso del cliente.',
                'password.min' => 'La password deve contenere almeno 8 caratteri.',
            ],
        )->validate();
    }
}
