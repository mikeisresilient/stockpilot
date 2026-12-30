<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Services\Business\ReportsService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportsController extends Controller
{
    public function show(
        Request $request,
        Business $business,
        ReportsService $reports
    ): JsonResponse {
        [$from, $to] = $this->validatedPeriod($request);

        return response()->json([
            'message' => 'Reports retrieved successfully.',
            'data' => $reports->generate(
                $request->user(),
                $business,
                $from,
                $to
            ),
        ]);
    }

    public function export(
        Request $request,
        Business $business,
        ReportsService $reports
    ): StreamedResponse {
        [$from, $to] = $this->validatedPeriod($request);

        $csv = $reports->toCsv(
            $request->user(),
            $business,
            $from,
            $to
        );

        $filename = "stockpilot-report-{$from}-{$to}.csv";

        return response()->streamDownload(
            static function () use ($csv): void {
                echo $csv;
            },
            $filename,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * @return array{string, string}
     */
    private function validatedPeriod(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $validated['from']);
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $validated['to']);

        if ($from->diffInDays($to) > 365) {
            throw ValidationException::withMessages([
                'to' => ['The selected report period cannot exceed 366 days.'],
            ]);
        }

        return [$validated['from'], $validated['to']];
    }
}