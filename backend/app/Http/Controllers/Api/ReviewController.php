<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Review;
use App\Services\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** FR 11: rate the gym or trainer after each session (one review per booking). */
class ReviewController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'booking_id' => ['required', 'integer'],
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        $athlete = $request->user()->athlete;
        $booking = Booking::where('athlete_id', $athlete->athlete_id)->findOrFail($data['booking_id']);

        if ($booking->review()->exists()) {
            return response()->json(['message' => 'You already reviewed this session.'], 409);
        }

        if (! in_array($booking->status, ['confirmed', 'completed'], true) || ! $booking->hasEnded()) {
            return response()->json(['message' => 'You can review a session after it has taken place.'], 409);
        }

        if ($booking->attendance === 'missed') {
            return response()->json(['message' => 'You were marked as not there, so you cannot review this session.'], 409);
        }

        $review = Review::create([
            'athlete_id' => $athlete->athlete_id,
            'booking_id' => $booking->booking_id,
            'trainer_id' => $booking->trainer_id,
            'nutritionist_id' => $booking->nutritionist_id,
            'gym_id' => $booking->gym_id,
            'rating' => $data['rating'],
            'comment' => $data['comment'] ?? null,
        ]);

        if ($booking->status === 'confirmed') {
            $booking->update(['status' => 'completed']);
        }

        Notifier::send(
            $booking->providerUser(),
            'New review',
            "{$request->user()->name} rated your session {$data['rating']}/5.",
            'booking',
            '/bookings'
        );

        return response()->json(['message' => 'Thank you for your review!', 'data' => $review->load('athlete.user')->toApiArray()], 201);
    }
}
