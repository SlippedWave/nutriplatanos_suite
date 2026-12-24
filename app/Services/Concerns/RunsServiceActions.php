<?php

namespace App\Services\Concerns;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

trait RunsServiceActions
{
    /**
     * Run a mutation in a transaction and translate failures into the
     * service-layer response array.
     */
    protected function runAction(string $errorPrefix, Closure $action): array
    {
        try {
            return DB::transaction($action);
        } catch (ValidationException $e) {
            return [
                'success' => false,
                'message' => 'Error de validación: ' . collect($e->errors())->flatten()->first(),
                'validation-errors' => $e->errors(),
                'type' => 'validation-exception',
            ];
        } catch (AuthorizationException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'type' => 'authorization',
            ];
        } catch (\Exception $e) {
            report($e);

            return [
                'success' => false,
                'message' => $errorPrefix . ': ' . $e->getMessage(),
                'type' => 'exception',
            ];
        }
    }
}
