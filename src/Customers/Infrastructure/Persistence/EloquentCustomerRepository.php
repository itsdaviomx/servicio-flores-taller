<?php

declare(strict_types=1);

namespace Workshop\Customers\Infrastructure\Persistence;

use Workshop\Customers\Domain\Customer;
use Workshop\Customers\Domain\CustomerDetails;
use Workshop\Customers\Domain\CustomerId;
use Workshop\Customers\Domain\CustomerRepository;
use Workshop\Customers\Domain\EmailAddress;
use Workshop\Customers\Domain\PhoneNumber;
use Workshop\Customers\Domain\TaxId;
use Workshop\Customers\Domain\TaxProfile;

/** Adaptador: implementa el puerto CustomerRepository con Eloquent. */
final class EloquentCustomerRepository implements CustomerRepository
{
    public function find(CustomerId $id): ?Customer
    {
        $record = CustomerRecord::query()->find($id->toString());

        return $record === null ? null : $this->toDomain($record);
    }

    public function exists(CustomerId $id): bool
    {
        return CustomerRecord::query()->whereKey($id->toString())->exists();
    }

    public function wasDeleted(CustomerId $id): bool
    {
        return CustomerRecord::onlyTrashed()->whereKey($id->toString())->exists();
    }

    public function save(Customer $customer): void
    {
        $record = CustomerRecord::query()->find($customer->id()->toString()) ?? new CustomerRecord;
        $details = $customer->details();
        $tax = $details->taxProfile;

        $record->id = $customer->id()->toString();
        $record->name = $details->name;
        $record->phone = $details->phone?->toString();
        $record->whatsapp = $details->whatsapp?->toString();
        $record->email = $details->email?->toString();
        $record->notes = $details->notes;
        $record->tax_id = $tax->taxId?->toString();
        $record->legal_name = $tax->legalName;
        $record->tax_regime = $tax->taxRegime;
        $record->tax_zip = $tax->taxZip;
        $record->cfdi_use = $tax->cfdiUse;
        $record->save();
    }

    public function delete(CustomerId $id): void
    {
        CustomerRecord::query()->whereKey($id->toString())->delete();
    }

    private function toDomain(CustomerRecord $record): Customer
    {
        return Customer::register(
            CustomerId::fromString($record->id),
            new CustomerDetails(
                $record->name,
                PhoneNumber::fromNullable($record->phone),
                PhoneNumber::fromNullable($record->whatsapp),
                EmailAddress::fromNullable($record->email),
                $record->notes,
                new TaxProfile(
                    TaxId::fromNullable($record->tax_id),
                    $record->legal_name,
                    $record->tax_regime,
                    $record->tax_zip,
                    $record->cfdi_use,
                ),
            ),
        );
    }
}
