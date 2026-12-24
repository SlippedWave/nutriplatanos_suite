<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Note;
use App\Models\Route;
use App\Services\Concerns\RunsServiceActions;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Auth;

class ExpenseService
{
    use RunsServiceActions;

    /**
     * Create a new expense with proper validation and permissions
     */
    public function createExpense(array $data): array
    {
        return $this->runAction('Error al crear gasto', function () use ($data) {
            $validated = $this->validateExpenseData($this->withOwner($data));
            $this->authorizeRoute((int) $validated['route_id']);

            $expense = Expense::create($validated);

            if (!empty($data['notes'])) {
                $this->createExpenseNote($expense, $data['notes']);
            }

            return [
                'success' => true,
                'type' => 'success',
                'expense' => $expense,
                'message' => 'Gasto creado exitosamente.',
            ];
        });
    }

    /**
     * Update an existing expense
     */
    public function updateExpense(int $id, array $data): array
    {
        return $this->runAction('Error al actualizar gasto', function () use ($id, $data) {
            $expense = Expense::findOrFail($id);
            if (Gate::denies('update', $expense)) {
                throw new AuthorizationException('Solo puedes editar gastos de tus rutas activas.');
            }

            $validated = $this->validateExpenseData($this->withOwner($data, $expense->user_id));
            if ((int) $validated['route_id'] !== (int) $expense->route_id) {
                $this->authorizeRoute((int) $validated['route_id']);
            }

            $expense->update($validated);
            $this->createExpenseNote($expense, "Gasto actualizado el " . now()->format('d/m/Y H:i') . " por " . Auth::user()->name);

            if (!empty($data['notes'])) {
                $this->createExpenseNote($expense, $data['notes']);
            }

            return [
                'success' => true,
                'type' => 'success',
                'expense' => $expense,
                'message' => 'Gasto actualizado exitosamente.',
            ];
        });
    }

    /**
     * Delete an existing expense
     */
    public function deleteExpense(int $id): array
    {
        return $this->runAction('Error al eliminar gasto', function () use ($id) {
            $expense = Expense::findOrFail($id);
            if (Gate::denies('delete', $expense)) {
                throw new AuthorizationException('Solo puedes eliminar gastos de tus rutas activas.');
            }

            $expense->delete();
            $this->createExpenseNote($expense, 'Gasto eliminado el ' . now()->format('d/m/Y H:i') . ' por ' . Auth::user()->name);

            return ['success' => true, 'type' => 'success', 'message' => 'Gasto eliminado exitosamente.'];
        });
    }

    /**
     * Carriers can only register expenses under their own name.
     */
    private function withOwner(array $data, ?int $currentOwner = null): array
    {
        $default = $currentOwner ?? Auth::id();
        $data['user_id'] = Auth::user()->isCarrier() ? $default : ($data['user_id'] ?? $default);

        return $data;
    }

    private function authorizeRoute(int $routeId): void
    {
        if (Gate::denies('operate', Route::findOrFail($routeId))) {
            throw new AuthorizationException('Solo puedes registrar gastos en tus rutas activas.');
        }
    }

    public function getTotalAmount(
        string $search = '',
        bool $includeDeletedExpenses = false,
        ?int $user_id = null,
        ?int $route_id = null,
        ?string $startDate = null,
        ?string $endDate = null
    ): float {
        $query = Expense::query();

        if ($includeDeletedExpenses) {
            $query->withTrashed();
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('amount', 'like', "%{$search}%");
            });
        }

        if ($user_id) {
            $query->where('user_id', $user_id);
        }

        if ($route_id) {
            $query->where('route_id', $route_id);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [
                $startDate . ' 00:00:00',
                $endDate . ' 23:59:59',
            ]);
        }

        return $query->sum('amount');
    }

    /**
     * Validate expense data
     */
    protected function validateExpenseData(array $data): array
    {
        return validator($data, [
            'user_id' => ['required', 'exists:users,id'],
            'route_id' => ['required', 'exists:routes,id'],
            'amount' => ['required', 'numeric', 'min:0'],
            'description' => ['required', 'string', 'max:255'],
            'date' => ['nullable', 'date'],
        ])->validate();
    }

    /**
     * Create a note for the expense
     */
    protected function createExpenseNote(Expense $expense, string $noteContent): void
    {
        Note::create([
            'notable_type' => Expense::class,
            'notable_id' => $expense->id,
            'user_id' => Auth::id(),
            'content' => $noteContent,
            'type' => 'expense',
        ]);
    }

    public function searchExpenses(
        string $search,
        string $sortField = 'created_at',
        string $sortDirection = 'desc',
        int $perPage = 10,
        bool $includeDeletedExpenses = false,
        ?int $user_id = null,
        ?int $route_id = null,
        ?string $startDate = null,
        ?string $endDate = null
    ) {
        $query = Expense::query();

        if ($includeDeletedExpenses) {
            $query->withTrashed();
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('description', 'like', "%{$search}%")
                    ->orWhere('amount', 'like', "%{$search}%");
            });
        }

        if ($user_id) {
            $query->where('user_id', $user_id);
        }

        if ($route_id) {
            $query->where('route_id', $route_id);
        }

        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [
                $startDate . ' 00:00:00',
                $endDate . ' 23:59:59',
            ]);
        }

        return $query->with(['route', 'user'])->orderBy($sortField, $sortDirection)
            ->paginate($perPage);
    }
}
