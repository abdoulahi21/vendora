<?php

namespace App\Http\Controllers;

use App\Models\Sale;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StoreReportController extends Controller
{
    public function index(Request $request, Store $store): InertiaResponse
    {
        $period = $this->period($request, $store);
        $transactions = $this->transactionQuery($store, $period['start'], $period['end'])
            ->latest('sold_at')
            ->get();
        $variants = $store->productVariants()
            ->with('product:id,name')
            ->whereHas('product')
            ->orderBy('stock_quantity')
            ->orderBy('product_id')
            ->get();

        return Inertia::render('stores/Reports', [
            'store' => [
                'id' => $store->id,
                'name' => $store->name,
                'currency' => $store->currency,
            ],
            'filters' => [
                'from' => $period['from'],
                'to' => $period['to'],
            ],
            'summary' => [
                'transactions' => $transactions->count(),
                'net_sales' => $transactions->sum(
                    fn (Sale $sale): float => max(0.0, (float) $sale->total - (float) ($sale->returned_amount ?? 0)),
                ),
                'net_collected' => $transactions->sum(
                    fn (Sale $sale): float => max(0.0, (float) ($sale->paid_amount ?? 0) - (float) ($sale->refunded_amount ?? 0)),
                ),
                'outstanding' => $transactions->sum(
                    fn (Sale $sale): float => max(
                        0.0,
                        (float) $sale->total
                            - (float) ($sale->returned_amount ?? 0)
                            - (float) ($sale->paid_amount ?? 0)
                            + (float) ($sale->refunded_amount ?? 0),
                    ),
                ),
                'refund_due' => $transactions->sum(
                    fn (Sale $sale): float => max(
                        0.0,
                        (float) ($sale->paid_amount ?? 0)
                            - (float) ($sale->refunded_amount ?? 0)
                            - (float) $sale->total
                            + (float) ($sale->returned_amount ?? 0),
                    ),
                ),
                'inventory_value' => $variants->sum(
                    fn ($variant): float => (float) $variant->stock_quantity * (float) ($variant->price ?? 0),
                ),
                'low_stock' => $variants->filter(
                    fn ($variant): bool => (float) $variant->reorder_level > 0
                        && (float) $variant->stock_quantity <= (float) $variant->reorder_level,
                )->count(),
            ],
            'transactions' => $transactions->take(100)->values(),
            'inventory' => $variants->take(100)->values(),
            'transaction_export_url' => route('stores.reports.transactions.export', [
                $store,
                'from' => $period['from'],
                'to' => $period['to'],
            ]),
            'inventory_export_url' => route('stores.reports.inventory.export', $store),
        ]);
    }

    public function exportTransactions(Request $request, Store $store): StreamedResponse
    {
        $period = $this->period($request, $store);
        $transactions = $this->transactionQuery($store, $period['start'], $period['end'])
            ->latest('sold_at')
            ->get();

        return Response::streamDownload(function () use ($transactions): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Impossible d’ouvrir le flux CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Référence',
                'Type',
                'Client',
                'Date',
                'Statut',
                'Total initial',
                'Retours',
                'Encaissé net',
                'Reste dû',
                'À rembourser',
            ], ';', '"', '');

            foreach ($transactions as $sale) {
                fputcsv($output, [
                    $this->csvCell($sale->order_number),
                    $sale->type === 'order' ? 'Commande' : 'Vente',
                    $this->csvCell($sale->customer_id === null ? 'Client comptoir' : $sale->customer->name),
                    $sale->sold_at->toDateTimeString(),
                    $sale->status,
                    number_format((float) $sale->total, 2, '.', ''),
                    number_format((float) ($sale->returned_amount ?? 0), 2, '.', ''),
                    number_format(max(0.0, (float) ($sale->paid_amount ?? 0) - (float) ($sale->refunded_amount ?? 0)), 2, '.', ''),
                    number_format(max(
                        0.0,
                        (float) $sale->total
                            - (float) ($sale->returned_amount ?? 0)
                            - (float) ($sale->paid_amount ?? 0)
                            + (float) ($sale->refunded_amount ?? 0),
                    ), 2, '.', ''),
                    number_format(max(
                        0.0,
                        (float) ($sale->paid_amount ?? 0)
                            - (float) ($sale->refunded_amount ?? 0)
                            - (float) $sale->total
                            + (float) ($sale->returned_amount ?? 0),
                    ), 2, '.', ''),
                ], ';', '"', '');
            }

            fclose($output);
        }, "vendora-transactions-{$period['from']}-{$period['to']}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function exportInventory(Store $store): StreamedResponse
    {
        $variants = $store->productVariants()
            ->with('product:id,name')
            ->whereHas('product')
            ->orderBy('product_id')
            ->orderBy('name')
            ->get();

        return Response::streamDownload(function () use ($variants): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Impossible d’ouvrir le flux CSV.');
            }

            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, [
                'Produit',
                'Variante',
                'SKU',
                'Stock',
                'Seuil de réapprovisionnement',
                'Prix unitaire',
                'Valeur du stock',
            ], ';', '"', '');

            foreach ($variants as $variant) {
                fputcsv($output, [
                    $this->csvCell($variant->product->name),
                    $this->csvCell($variant->name),
                    $this->csvCell($variant->sku),
                    number_format((float) $variant->stock_quantity, 3, '.', ''),
                    number_format((float) $variant->reorder_level, 3, '.', ''),
                    $variant->price === null ? '' : number_format((float) $variant->price, 2, '.', ''),
                    $variant->price === null
                        ? ''
                        : number_format((float) $variant->stock_quantity * (float) $variant->price, 2, '.', ''),
                ], ';', '"', '');
            }

            fclose($output);
        }, "vendora-stock-{$store->slug}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{from: string, to: string, start: CarbonImmutable, end: CarbonImmutable}
     */
    private function period(Request $request, Store $store): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $from = $validated['from'] ?? now($store->timezone)->startOfMonth()->toDateString();
        $to = $validated['to'] ?? now($store->timezone)->toDateString();

        if ($from > $to) {
            throw ValidationException::withMessages([
                'to' => 'La date de fin doit être postérieure ou égale à la date de début.',
            ]);
        }

        return [
            'from' => $from,
            'to' => $to,
            'start' => CarbonImmutable::parse($from, $store->timezone)->startOfDay()->utc(),
            'end' => CarbonImmutable::parse($to, $store->timezone)->endOfDay()->utc(),
        ];
    }

    /** @return HasMany<Sale, Store> */
    private function transactionQuery(Store $store, CarbonImmutable $start, CarbonImmutable $end): HasMany
    {
        return $store->sales()
            ->whereBetween('sold_at', [$start, $end])
            ->with('customer:id,name')
            ->withSum('payments as paid_amount', 'amount')
            ->withSum('refunds as refunded_amount', 'amount')
            ->withSum('returns as returned_amount', 'total');
    }

    private function csvCell(?string $value): string
    {
        $value ??= '';

        return preg_match('/^[\t\r\n ]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
