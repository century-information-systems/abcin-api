<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SendCoordinatorMessageRequest;
use App\Http\Requests\StoreCoordinatorRequest;
use App\Http\Requests\UpdateCoordinatorRequest;
use App\Http\Resources\CoordinatorResource;
use App\Mail\CoordinatorMessageMail;
use App\Models\Coordinator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class CoordinatorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $coordinators = Coordinator::query()
            ->when($request->query('zone'), fn ($q, $v) => $q->where('zone', $v))
            ->when($request->query('state'), fn ($q, $v) => $q->where('state', $v))
            ->orderBy('name')
            ->get();

        return response()->json([
            'success' => true,
            'data' => CoordinatorResource::collection($coordinators),
        ]);
    }

    public function store(StoreCoordinatorRequest $request): JsonResponse
    {
        $coordinator = Coordinator::create($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Coordinator added.',
            'data' => new CoordinatorResource($coordinator),
        ], 201);
    }

    public function update(UpdateCoordinatorRequest $request, Coordinator $coordinator): JsonResponse
    {
        $coordinator->update($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Coordinator updated.',
            'data' => new CoordinatorResource($coordinator),
        ]);
    }

    public function destroy(Request $request, Coordinator $coordinator): JsonResponse
    {
        abort_unless($request->user()->hasRole('super_admin'), 403);

        $coordinator->delete();

        return response()->json(['success' => true, 'message' => 'Coordinator deleted.']);
    }

    public function message(SendCoordinatorMessageRequest $request, Coordinator $coordinator): JsonResponse
    {
        Mail::to($coordinator->email)->queue(
            new CoordinatorMessageMail($request->string('subject')->value(), $request->string('body')->value())
        );

        return response()->json(['success' => true, 'message' => 'Message sent.']);
    }
}