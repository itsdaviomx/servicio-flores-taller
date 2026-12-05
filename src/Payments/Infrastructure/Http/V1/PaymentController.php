<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Workshop\Payments\Application\CancelPayment;
use Workshop\Payments\Application\PatchPayment;
use Workshop\Payments\Application\Queries\PaymentQueries;
use Workshop\Payments\Application\Queries\PaymentSortField;
use Workshop\Payments\Application\RecordPayment;
use Workshop\Payments\Domain\PaymentId;
use Workshop\Payments\Domain\PaymentNotFound;
use Workshop\Shared\Application\Sort;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\EntityTag;
use Workshop\Shared\Infrastructure\Http\ListQuery;
use Workshop\Shared\Infrastructure\Http\PaginatedResponse;
use Workshop\WorkOrders\Domain\WorkOrderId;
use Workshop\WorkOrders\Domain\WorkOrderNotFound;

/**
 * Adaptador de entrada HTTP de pagos. Toda respuesta con un pago lleva su
 * ETag y cómo queda la cuenta de la orden; el alta exige Idempotency-Key y
 * los cambios, If-Match.
 */
final readonly class PaymentController
{
    public function __construct(private PaymentQueries $queries) {}

    public function index(Request $request, string $workOrder): JsonResponse
    {
        $id = WorkOrderId::fromString($workOrder);
        $list = ListQuery::fromRequest(
            $request,
            PaymentSortField::class,
            defaultSort: [new Sort(PaymentSortField::PaidOn)],
            searchable: false,
        );
        $newestFirst = $list->sorts[0]->descending ?? false;

        $page = $this->queries->forOrder($id, $list->page, $newestFirst) ?? throw WorkOrderNotFound::withId($id);

        return PaginatedResponse::make($page, $request, PaymentsJson::payment(...));
    }

    public function store(PaymentRequest $request, string $workOrder, RecordPayment $record): JsonResponse
    {
        $id = $record->handle(WorkOrderId::fromString($workOrder), $request->toInput());

        return $this->respondWith($id, 201, ['Location' => route('api.v1.payments.show', ['payment' => $id->toString()])]);
    }

    public function show(Request $request, string $payment): JsonResponse
    {
        ApiJson::includes($request, []);

        return $this->respondWith(PaymentId::fromString($payment));
    }

    public function patch(PaymentPatchRequest $request, string $payment, PatchPayment $patch): JsonResponse
    {
        $id = PaymentId::fromString($payment);
        $patch->handle($id, EntityTag::expectedVersion($request), $request->changes());

        return $this->respondWith($id);
    }

    /** Cancela con motivo: responde el pago ya cancelado y el saldo que queda. */
    public function cancel(PaymentCancellationRequest $request, string $payment, CancelPayment $cancel): JsonResponse
    {
        $id = PaymentId::fromString($payment);
        $cancel->handle($id, EntityTag::expectedVersion($request), $request->reason());

        return $this->respondWith($id);
    }

    /** @param  array<string, string>  $headers */
    private function respondWith(PaymentId $id, int $status = 200, array $headers = []): JsonResponse
    {
        $view = $this->queries->find($id) ?? throw PaymentNotFound::withId($id);

        return ApiJson::data(PaymentsJson::payment($view), $status, ['ETag' => EntityTag::forVersion($view->version), ...$headers]);
    }
}
