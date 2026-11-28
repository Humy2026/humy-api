<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListBookingsRequest;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\TransitionBookingRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Services\BookingManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BookingController extends Controller
{
    public function index(ListBookingsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();
        $query = Booking::query()->visibleTo($request->user())->with(['customer:id,name', 'carer:id,name']);
        if (isset($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }

        return BookingResource::collection($query->orderByDesc('starts_at')->orderByDesc('id')
            ->paginate($filters['per_page'] ?? 15)->appends($filters));
    }

    public function show(Request $request, string $booking): BookingResource
    {
        return new BookingResource(Booking::query()->visibleTo($request->user())->with(['customer:id,name', 'carer:id,name'])->findOrFail($booking));
    }

    public function store(StoreBookingRequest $request, BookingManager $manager): JsonResponse
    {
        return (new BookingResource($manager->create($request->user(), $request->validated())
            ->load(['customer:id,name', 'carer:id,name'])))->response()->setStatusCode(201);
    }

    public function transition(TransitionBookingRequest $request, string $booking, string $action, BookingManager $manager): BookingResource
    {
        $reason = $request->validated('motivo_rechazo') ?? $request->validated('motivo_cancelacion');

        return new BookingResource($manager->transition($request->user(), $booking, $action, $reason)
            ->load(['customer:id,name', 'carer:id,name']));
    }
}
