<?php

declare(strict_types=1);

namespace Workshop\WorkOrders\Infrastructure\Http\V1;

use Workshop\Shared\Infrastructure\Http\ApiRequest;
use Workshop\WorkOrders\Application\WorkOrderDetailsInput;

/**
 * Cuerpo de POST /quotes/{id}/work-order: solo la recepción del carro
 * (todo opcional). Partidas y descuento se copian de la cotización.
 */
final class QuoteConversionRequest extends ApiRequest
{
    public function rules(): array
    {
        return WorkOrderRules::details(withDiscount: false);
    }

    public function toInput(): WorkOrderDetailsInput
    {
        return WorkOrderRules::detailsInput($this);
    }
}
