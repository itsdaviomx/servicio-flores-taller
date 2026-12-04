<?php

declare(strict_types=1);

namespace Workshop\Customers\Domain;

/** Cliente del taller. Un cliente puede tener varios vehículos. */
final class Customer
{
    private function __construct(
        private readonly CustomerId $id,
        private CustomerDetails $details,
    ) {}

    public static function register(CustomerId $id, CustomerDetails $details): self
    {
        return new self($id, $details);
    }

    public function changeDetails(CustomerDetails $details): void
    {
        $this->details = $details;
    }

    public function id(): CustomerId
    {
        return $this->id;
    }

    public function details(): CustomerDetails
    {
        return $this->details;
    }
}
