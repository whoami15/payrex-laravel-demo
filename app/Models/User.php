<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use LegionHQ\LaravelPayrex\Concerns\HasPayrexCustomer;
use LegionHQ\LaravelPayrex\Data\Address;
use LegionHQ\LaravelPayrex\Data\BillingDetails;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasPayrexCustomer;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Provide this user's phone and address when creating or syncing a PayRex customer.
     */
    public function payrexCustomerBillingDetails(): ?BillingDetails
    {
        $nonEmpty = static fn (?string $value): ?string => ($value !== null && $value !== '') ? $value : null;

        $address = Address::make(
            line1: $nonEmpty($this->payrexStringAttribute('address_line1')),
            line2: $nonEmpty($this->payrexStringAttribute('address_line2')),
            city: $nonEmpty($this->payrexStringAttribute('city')),
            state: $nonEmpty($this->payrexStringAttribute('state')),
            postalCode: $nonEmpty($this->payrexStringAttribute('postal_code')),
            country: $nonEmpty($this->payrexStringAttribute('country')),
        );

        $billing = BillingDetails::make(
            phone: $nonEmpty($this->payrexStringAttribute('phone')),
            address: $address->toArray() !== [] ? $address : null,
        );

        return $billing->toArray() !== [] ? $billing : null;
    }
}
