<?php

declare(strict_types=1);

namespace Workshop\Payments\Application\Queries;

use Workshop\Payments\Domain\PaymentId;
use Workshop\Shared\Application\Page;
use Workshop\Shared\Application\PageRequest;
use Workshop\WorkOrders\Domain\WorkOrderId;

/** Puerto de lectura de pagos. */
interface PaymentQueries
{
    public function find(PaymentId $id): ?PaymentView;

    /**
     * Pagos de una orden por fecha de pago (por omisión, del primero al
     * último), cancelados incluidos; null si la orden no existe.
     *
     * @return Page<PaymentView>|null
     */
    public function forOrder(WorkOrderId $id, PageRequest $page, bool $newestFirst = false): ?Page;

    /**
     * Pagos vigentes (sin los cancelados) con fecha dentro del mes, del
     * primero al último.
     *
     * @return list<ReportedPayment>
     */
    public function paidIn(ReportMonth $month): array;
}
