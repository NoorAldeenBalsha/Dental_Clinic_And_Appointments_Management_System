<?php

namespace App\Http\Controllers;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;

abstract class Controller
{
    // Return a standardized JSON success response.
    public static function success(
        mixed $data = null,
        string $message = 'Operation completed successfully.',
        int $statusCode = 200
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'errors' => null,
        ], $statusCode);
    }

    // Return a standardized JSON error response.
    public static function error(
        string $message = 'An error occurred.',
        int $statusCode = 400,
        mixed $errors = null
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'message' => $message,
            'data' => null,
            'errors' => $errors,
        ], $statusCode);
    }

    // Return a standardized JSON paginated response.
    public static function pagination(
        LengthAwarePaginator|ResourceCollection $paginator,
        string $message = 'Data retrieved successfully.',
        int $statusCode = 200
    ): JsonResponse {
        $items = $paginator instanceof ResourceCollection
            ? $paginator->resolve()
            : $paginator->items();

        $underlyingPaginator = $paginator instanceof ResourceCollection
            ? $paginator->resource
            : $paginator;

        $meta = $underlyingPaginator instanceof LengthAwarePaginator
            ? [
                'current_page' => $underlyingPaginator->currentPage(),
                'last_page' => $underlyingPaginator->lastPage(),
                'per_page' => $underlyingPaginator->perPage(),
                'total' => $underlyingPaginator->total(),
                'from' => $underlyingPaginator->firstItem(),
                'to' => $underlyingPaginator->lastItem(),
            ]
            : null;

        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $items,
            'meta' => $meta,
            'errors' => null,
        ], $statusCode);
    }
}