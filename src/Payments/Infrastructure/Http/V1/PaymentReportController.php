<?php

declare(strict_types=1);

namespace Workshop\Payments\Infrastructure\Http\V1;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotAcceptableHttpException;
use Workshop\Payments\Application\Queries\MonthlyPaymentReport;
use Workshop\Payments\Application\Queries\ReportMonth;
use Workshop\Shared\Application\Clock;
use Workshop\Shared\Domain\InvalidValue;
use Workshop\Shared\Infrastructure\Http\ApiJson;
use Workshop\Shared\Infrastructure\Http\InvalidQueryParameter;

/**
 * GET /reports/payments?month=AAAA-MM (por omisión, el mes en curso del
 * taller): JSON para la pantalla o CSV para la contadora, según `Accept`.
 * No se pagina: es el mes completo.
 */
final readonly class PaymentReportController
{
    private const FORMATS = ['application/json', 'text/csv'];

    public function __construct(
        private MonthlyPaymentReport $reports,
        private Clock $clock,
    ) {}

    public function __invoke(Request $request): Response
    {
        $format = $this->format($request);
        $report = $this->reports->handle($this->month($request));

        if ($format === 'text/csv') {
            return new Response(PaymentReportCsv::render($report), 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => sprintf('attachment; filename="%s"', PaymentReportCsv::filename($report)),
                'Vary' => 'Accept',
            ]);
        }

        $response = ApiJson::data(PaymentsJson::report($report));
        $response->headers->set('Vary', 'Accept');

        return $response;
    }

    private function format(Request $request): string
    {
        // Sin Accept o con */*, JSON como el resto de la API.
        if ($request->getAcceptableContentTypes() === []) {
            return self::FORMATS[0];
        }

        return $request->prefers(self::FORMATS)
            ?? throw new NotAcceptableHttpException('Este reporte se entrega como application/json o text/csv.');
    }

    private function month(Request $request): ReportMonth
    {
        foreach (array_keys($request->query()) as $name) {
            if ($name !== 'month') {
                throw new InvalidQueryParameter((string) $name, sprintf('El parámetro "%s" no existe en este endpoint.', $name));
            }
        }

        $month = $request->query('month');

        if ($month === null) {
            return ReportMonth::of($this->clock->today());
        }

        try {
            return ReportMonth::fromString(is_string($month) ? $month : '');
        } catch (InvalidValue $error) {
            throw new InvalidQueryParameter('month', $error->getMessage());
        }
    }
}
