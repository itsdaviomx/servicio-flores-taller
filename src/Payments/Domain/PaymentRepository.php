<?php

declare(strict_types=1);

namespace Workshop\Payments\Domain;

/** Puerto de salida: dónde viven los pagos. */
interface PaymentRepository
{
    public function find(PaymentId $id): ?Payment;

    /** Alta o cambio; un cambio solo se guarda si la versión sigue siendo la leída. */
    public function save(Payment $payment): void;
}
