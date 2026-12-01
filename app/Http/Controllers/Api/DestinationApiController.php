<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Destination;
use Illuminate\Http\JsonResponse;

class DestinationApiController extends Controller
{
    public function index(): JsonResponse
    {
        $destinations = Destination::query()
            ->select([
                'id',
                'tenant_id',
                'name',
                'slug',
                'description',
                'location',
                'operating_hours',
                'facilities',
                'safety_guidelines',
                'gallery',
                'image',
                'created_at',
            ])
            ->orderBy('id')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Data destinasi berhasil diambil.',
            'data' => $destinations,
        ], 200);
    }

    public function show(string $id): JsonResponse
    {
        $destination = Destination::find($id);

        if (!$destination) {
            return response()->json([
                'success' => false,
                'message' => 'Destinasi tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail destinasi berhasil diambil.',
            'data' => $destination,
        ], 200);
    }
}