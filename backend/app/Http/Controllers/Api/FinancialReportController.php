<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinancialReportController extends Controller
{
    public function download(Request $request): StreamedResponse
    {
        abort_if($request->user()->role === 'tenant', 403);

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'property_id' => ['nullable', 'uuid'],
            'expense_category' => ['nullable', 'string', 'max:60'],
            'supplier_id' => ['nullable', 'uuid'],
        ]);
        $payments = $this->paymentsQuery($request);
        $expenses = $this->expensesQuery($request);

        if ($data['from'] ?? null) {
            $payments->whereDate('paid_at', '>=', $data['from']);
            $expenses->whereDate('incurred_at', '>=', $data['from']);
        }
        if ($data['to'] ?? null) {
            $payments->whereDate('paid_at', '<=', $data['to']);
            $expenses->whereDate('incurred_at', '<=', $data['to']);
        }
        if ($data['property_id'] ?? null) {
            $payments->whereHas('invoice.lease', fn (Builder $query) => $query->where('property_id', $data['property_id']));
            $expenses->where('property_id', $data['property_id']);
        }
        if ($data['expense_category'] ?? null) {
            $expenses->where('category', $data['expense_category']);
        }
        if ($data['supplier_id'] ?? null) {
            $expenses->where('supplier_id', $data['supplier_id']);
        }

        $paymentRows = $payments->orderBy('paid_at')->get();
        $expenseRows = $expenses->orderBy('incurred_at')->get();
        $currency = $request->user()->organization->currency;
        $cashFlow = $this->cashFlowByProperty($paymentRows, $expenseRows);

        $this->audit($request, $data, $paymentRows->count(), $expenseRows->count());

        $filename = sprintf('reporte-financiero-%s-a-%s.csv', $data['from'] ?? 'historico', $data['to'] ?? now()->toDateString());

        return response()->streamDownload(function () use ($data, $paymentRows, $expenseRows, $cashFlow, $currency): void {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            $write = static fn (array $row) => fputcsv($stream, $row, ';');
            $income = $paymentRows->sum('amount_minor');
            $expenseTotal = $expenseRows->sum('amount_minor');

            $write(['Reporte financiero Rentora']);
            $write(['Generado', now()->toIso8601String()]);
            $write(['Desde', $data['from'] ?? 'Histórico']);
            $write(['Hasta', $data['to'] ?? 'Actualidad']);
            if ($data['property_id'] ?? null) $write(['Propiedad', $data['property_id']]);
            if ($data['expense_category'] ?? null) $write(['Categoría de gasto', $data['expense_category']]);
            if ($data['supplier_id'] ?? null) $write(['Proveedor', $data['supplier_id']]);
            $write([]);
            $write(['Concepto', 'Importe (centavos)', 'Moneda']);
            $write(['Ingresos cobrados', $income, $currency]);
            $write(['Gastos registrados', $expenseTotal, $currency]);
            $write(['Flujo neto', $income - $expenseTotal, $currency]);
            $write([]);
            $write(['Flujo de caja por propiedad']);
            $write(['Código', 'Propiedad', 'Ingresos (centavos)', 'Gastos (centavos)', 'Neto (centavos)', 'Moneda']);
            foreach ($cashFlow as $row) {
                $write([$row['code'], $row['name'], $row['income'], $row['expenses'], $row['income'] - $row['expenses'], $currency]);
            }
            $write([]);
            $write(['Movimientos']);
            $write(['Tipo', 'Fecha', 'Código propiedad', 'Propiedad', 'Documento', 'Categoría / método', 'Proveedor', 'Concepto', 'Importe (centavos)', 'Moneda']);
            foreach ($paymentRows as $payment) {
                $property = $payment->invoice?->lease?->property;
                if ($property === null) {
                    continue;
                }
                $write(['Ingreso', $payment->paid_at?->toDateString(), $property->code, $property->name, $payment->invoice->code, $payment->method, '', 'Pago confirmado', $payment->amount_minor, $payment->currency]);
            }
            foreach ($expenseRows as $expense) {
                $write(['Gasto', $expense->incurred_at?->toDateString(), $expense->property->code, $expense->property->name, '', $expense->category, $expense->vendor, $expense->description, $expense->amount_minor, $expense->currency]);
            }
            fclose($stream);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function paymentsQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = Payment::query()
            ->where('organization_id', $user->organization_id)
            ->where('status', 'confirmed')
            ->with('invoice.lease.property');

        if ($user->role === 'owner') {
            $query->whereHas('invoice.lease.property', fn (Builder $builder) => $builder->where('owner_id', $user->id));
        }

        return $query;
    }

    private function expensesQuery(Request $request): Builder
    {
        $user = $request->user();
        $query = Expense::query()
            ->where('organization_id', $user->organization_id)
            ->with(['property', 'supplier:id,name']);

        if ($user->role === 'owner') {
            $query->whereHas('property', fn (Builder $builder) => $builder->where('owner_id', $user->id));
        }

        return $query;
    }

    private function cashFlowByProperty($payments, $expenses): array
    {
        $rows = [];
        foreach ($payments as $payment) {
            $property = $payment->invoice?->lease?->property;
            if ($property === null) {
                continue;
            }
            $rows[$property->id] ??= ['code' => $property->code, 'name' => $property->name, 'income' => 0, 'expenses' => 0];
            $rows[$property->id]['income'] += $payment->amount_minor;
        }
        foreach ($expenses as $expense) {
            $property = $expense->property;
            $rows[$property->id] ??= ['code' => $property->code, 'name' => $property->name, 'income' => 0, 'expenses' => 0];
            $rows[$property->id]['expenses'] += $expense->amount_minor;
        }

        return array_values($rows);
    }

    private function audit(Request $request, array $filters, int $payments, int $expenses): void
    {
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'organization_id' => $request->user()->organization_id,
            'actor_id' => $request->user()->id,
            'action' => 'report.financial_exported',
            'entity_type' => 'financial_report',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'after_data' => json_encode(['filters' => $filters, 'payments' => $payments, 'expenses' => $expenses]),
            'correlation_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
