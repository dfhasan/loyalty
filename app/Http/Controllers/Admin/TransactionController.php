<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TransactionType;
use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\LoyaltyProgram;
use App\Models\LoyaltyTransaction;
use App\Support\Filters\TransactionFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionController extends Controller
{
    private const FILTERS = ['type', 'employee', 'program', 'from', 'to'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $canViewAll = $user->can('view-all-transactions');
        $filters = $request->only(self::FILTERS);
        $manageCustomers = $user->can('manage-customers');

        $transactions = $this->query($request)->paginate(25)->withQueryString()
            ->through(fn (LoyaltyTransaction $t) => [
                'id' => $t->id,
                'type' => $t->type->value,
                'quantity' => $t->quantity,
                'note' => $t->note,
                'created_at' => $t->created_at?->toIso8601String(),
                // Staff see "Sarah K." only; managers get the full name and a link.
                'customer' => $t->card?->customer ? [
                    'id' => $manageCustomers ? $t->card->customer->id : null,
                    'name' => $manageCustomers ? $t->card->customer->name : $t->card->customer->displayName(),
                ] : null,
                'display_code' => $t->card?->display_code,
                'program' => $t->card?->program?->name,
                'item' => $t->item?->name,
                'employee' => $t->employee ? ($t->employee->user?->name ?? $t->employee->email) : null,
            ]);

        return Inertia::render('Transactions/Index', [
            'transactions' => $transactions,
            'filters' => (object) $filters,
            'types' => array_map(fn (TransactionType $t) => $t->value, TransactionType::cases()),
            'programs' => LoyaltyProgram::query()->withTrashed()->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name]),
            'employees' => $canViewAll
                ? Employee::query()->withTrashed()->with('user')->orderBy('id')->get()->map(fn ($e) => ['id' => $e->id, 'name' => $e->user?->name ?? $e->email])
                : [],
            'canExport' => $canViewAll,
        ]);
    }

    /** Streams the filtered rows; never buffers the whole ledger in memory. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->query($request);
        $timezone = $this->timezone($request);
        $filename = 'transactions-'.now($timezone)->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($query, $timezone) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so spreadsheet apps read Arabic names correctly
            fputcsv($out, ['date', 'type', 'quantity', 'customer', 'card_code', 'program', 'service', 'employee', 'note']);

            foreach ($query->lazy(500) as $t) {
                fputcsv($out, array_map(self::cell(...), [
                    $t->created_at?->setTimezone($timezone)->format('Y-m-d H:i'),
                    $t->type->value,
                    $t->quantity,
                    $t->card?->customer?->name,
                    $t->card?->display_code,
                    $t->card?->program?->name,
                    $t->item?->name,
                    $t->employee ? ($t->employee->user?->name ?? $t->employee->email) : null,
                    $t->note,
                ]));
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function query(Request $request): Builder
    {
        return TransactionFilter::apply(
            LoyaltyTransaction::query()->with(['card.customer', 'card.program', 'employee.user', 'item']),
            $request->only(self::FILTERS),
            $request->user(),
            $this->timezone($request),
        );
    }

    private function timezone(Request $request): string
    {
        return $request->user()->business()?->timezone ?: config('app.timezone');
    }

    /** Neutralise spreadsheet formula injection in free text (names, notes). */
    private static function cell(mixed $value): mixed
    {
        if (is_string($value) && $value !== '' && ! is_numeric($value) && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$value;
        }

        return $value;
    }
}
