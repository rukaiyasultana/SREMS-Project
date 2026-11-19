<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\Property;
use App\Models\PropertyImage;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PropertyController extends Controller
{
    private function ensureCanManage(Request $request)
    {
        $user = $request->user();

        if (!$user || !in_array($user->role, ['admin', 'authority'], true)) {
            return response()->json([
                'message' => 'You are not authorized to manage properties.',
            ], 403);
        }

        return null;
    }

    private function normalizeValue($value)
    {
        if (!is_string($value)) {
            return $value;
        }

        return strtolower(str_replace(
            [' ', '-'],
            '_',
            trim($value)
        ));
    }

    private function normalizePropertyInput(Request $request): void
    {
        $normalized = [];

        foreach (['property_type', 'status'] as $field) {
            if ($request->exists($field)) {
                $normalized[$field] = $this->normalizeValue(
                    $request->input($field)
                );
            }
        }

        if ($normalized) {
            $request->merge($normalized);
        }
    }

    private function propertyRules(bool $updating = false): array
    {
        $sometimes = $updating ? ['sometimes'] : [];

        return [
            'property_code' => [
                ...$sometimes,
                'required',
                'string',
                'max:50',
                Rule::unique('properties', 'property_code')
                    ->ignore(request()->route('property')?->id),
            ],
            'property_name' => [
                ...$sometimes,
                'required',
                'string',
                'max:255',
            ],
            'project_name' => [
                ...$sometimes,
                'nullable',
                'string',
                'max:255',
            ],
            'property_type' => [
                ...$sometimes,
                'required',
                Rule::in([
                    'apartment',
                    'flat',
                    'house',
                    'land',
                    'commercial',
                    'office',
                    'shop',
                    'other',
                ]),
            ],
            'location' => [
                ...$sometimes,
                'required',
                'string',
                'max:2000',
            ],
            'size_sqft' => [
                ...$sometimes,
                'nullable',
                'numeric',
                'gt:0',
            ],
            'bedrooms' => [
                ...$sometimes,
                'nullable',
                'integer',
                'min:0',
                'max:20',
            ],
            'min_down_payment_percentage' => [
                ...$sometimes,
                'nullable',
                'numeric',
                'min:60',
                'max:100',
            ],
            'approved_installment_months' => [
                ...$sometimes,
                'nullable',
                'integer',
                'min:1',
                'max:12',
            ],
            'price' => [
                ...$sometimes,
                'required',
                'numeric',
                'min:0',
            ],
            'status' => [
                ...$sometimes,
                'required',
                Rule::in([
                    'available',
                    'reserved',
                    'sold',
                    'rented',
                    'under_construction',
                    'unavailable',
                ]),
            ],
            'description' => [
                ...$sometimes,
                'nullable',
                'string',
                'max:10000',
            ],
        ];
    }

    public function index(Request $request)
    {
        $query = Property::query()
            ->with(['creator:id,name', 'images']);

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('property_code', 'like', "%{$search}%")
                    ->orWhere('property_name', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $this->normalizeValue(
                $request->input('status')
            ));
        }

        if ($request->filled('property_type')) {
            $query->where('property_type', $this->normalizeValue(
                $request->input('property_type')
            ));
        }

        return response()->json($query->latest()->paginate(10));
    }

    public function store(Request $request)
    {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        $this->normalizePropertyInput($request);
        $validated = $request->validate($this->propertyRules());

        $validated['created_by'] = $request->user()->id;
        $property = Property::create($validated);

        return response()->json([
            'message' => 'Property created successfully.',
            'property' => $property->load([
                'creator:id,name',
                'images',
            ]),
        ], 201);
    }

    public function show(Property $property)
    {
        return response()->json([
            'property' => $property->load([
                'creator:id,name',
                'images',
            ]),
        ]);
    }

    public function update(Request $request, Property $property)
    {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        $this->normalizePropertyInput($request);
        $validated = $request->validate(
            $this->propertyRules(true)
        );

        if (
            ($validated['status'] ?? null) === 'available' &&
            Booking::where('property_id', $property->id)
                ->where('status', 'approved')
                ->exists()
        ) {
            return response()->json([
                'message' => 'This property has an approved booking and cannot be marked available.',
            ], 422);
        }

        $property->update($validated);

        return response()->json([
            'message' => 'Property updated successfully.',
            'property' => $property->fresh()->load([
                'creator:id,name',
                'images',
            ]),
        ]);
    }

    public function uploadImages(Request $request, Property $property)
    {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        $validated = $request->validate([
            'replace_existing' => ['sometimes', 'boolean'],
            'images' => ['required', 'array', 'min:1', 'max:10'],
            'images.*' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
        ]);

        $replaceExisting = $request->boolean('replace_existing');

        $oldImages = $replaceExisting
            ? $property->images()->get()
            : collect();

        $oldImagePaths = $oldImages
            ->pluck('image_path')
            ->filter()
            ->all();

        $oldImageIds = $oldImages->modelKeys();

        $storedFiles = [];
        $savedImages = [];

        try {
            foreach ($validated['images'] as $image) {
                $path = $image->store('properties', 'public');

                if (!$path) {
                    throw new \RuntimeException(
                        'An image could not be saved.'
                    );
                }

                $storedFiles[] = [
                    'path' => $path,
                    'name' => $image->getClientOriginalName(),
                ];
            }

            DB::transaction(function () use (
                $property,
                $storedFiles,
                $replaceExisting,
                $oldImageIds,
                &$savedImages
            ) {
                foreach ($storedFiles as $file) {
                    $savedImages[] = PropertyImage::create([
                        'property_id' => $property->id,
                        'image_path' => $file['path'],
                        'image_name' => $file['name'],
                    ]);
                }

                if ($replaceExisting && !empty($oldImageIds)) {
                    PropertyImage::where('property_id', $property->id)
                        ->whereIn('id', $oldImageIds)
                        ->delete();
                }
            });
        } catch (\Throwable $e) {
            foreach ($storedFiles as $file) {
                try {
                    Storage::disk('public')->delete($file['path']);
                } catch (\Throwable $cleanupException) {
                    report($cleanupException);
                }
            }

            throw $e;
        }

        foreach ($oldImagePaths as $oldImagePath) {
            try {
                Storage::disk('public')->delete($oldImagePath);
            } catch (\Throwable $cleanupException) {
                report($cleanupException);
            }
        }

        return response()->json([
            'message' => $replaceExisting
                ? 'Property images replaced successfully.'
                : 'Property images uploaded successfully.',
            'images' => collect($savedImages)->map(fn($image) => [
                'id' => $image->id,
                'image_name' => $image->image_name,
                'image_path' => $image->image_path,
                'url' => Storage::disk('public')->url($image->image_path),
            ])->values(),
        ], 201);
    }
    public function deleteImage(
        Request $request,
        Property $property,
        PropertyImage $image
    ) {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        if ($image->property_id !== $property->id) {
            return response()->json([
                'message' => 'Image does not belong to this property.',
            ], 404);
        }

        Storage::disk('public')->delete($image->image_path);
        $image->delete();

        return response()->json([
            'message' => 'Property image deleted successfully.',
        ]);
    }

    public function archived(Request $request)
    {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        $query = Property::onlyTrashed()
            ->with(['creator:id,name', 'images']);

        if ($request->filled('search')) {
            $search = $request->input('search');

            $query->where(function ($q) use ($search) {
                $q->where('property_code', 'like', "%{$search}%")
                    ->orWhere('property_name', 'like', "%{$search}%")
                    ->orWhere('project_name', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        return response()->json($query->latest('deleted_at')->paginate(10));
    }

    public function destroy(Request $request, Property $property)
    {
        if ($response = $this->ensureCanManage($request)) {
            return $response;
        }

        $toCents = static function ($amount): int {
            $parts = explode('.', (string) $amount, 2);
            $whole = (int) ($parts[0] ?? 0);
            $fraction = str_pad(substr($parts[1] ?? '0', 0, 2), 2, '0');

            return ($whole * 100) + (int) $fraction;
        };

        try {
            $result = DB::transaction(function () use ($property, $toCents) {

                // Lock order: Property -> Bookings -> Payments -> Refunds -> Appointments
                $lockedProperty = Property::whereKey($property->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $bookings = Booking::where('property_id', $lockedProperty->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $bookingIds = $bookings->pluck('id');

                $payments = Payment::whereIn('booking_id', $bookingIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $refunds = Refund::whereIn('booking_id', $bookingIds)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get()
                    ->keyBy('booking_id');

                $appointments = Appointment::where('property_id', $lockedProperty->id)
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                // Pending payments must be resolved first.
                if ($payments->contains('status', 'pending')) {
                    return [
                        'error' => 'This property cannot be archived while pending payments exist. Admin must resolve them first.',
                    ];
                }

                // All active bookings must be cancelled by Admin.
                if ($bookings->contains(fn ($booking) =>
                    in_array($booking->status, ['pending', 'approved'], true)
                )) {
                    return [
                        'error' => 'Cancel all pending or approved bookings before archiving this property.',
                    ];
                }

                // Verify the full refund and customer confirmation for every booking.
                foreach ($bookings as $booking) {
                    $bookingPayments = $payments->where('booking_id', $booking->id);

                    $approvedTotalCents = $bookingPayments
                        ->where('status', 'approved')
                        ->sum(fn ($payment) => $toCents($payment->amount));

                    $refund = $refunds->get($booking->id);

                    if ($approvedTotalCents > 0) {
                        if (!$refund) {
                            return [
                                'error' => "Booking #{$booking->id} has approved payments but no refund record.",
                            ];
                        }

                        if ($toCents($refund->amount) !== $approvedTotalCents) {
                            return [
                                'error' => "Booking #{$booking->id} does not have a complete full refund.",
                            ];
                        }

                        if (
                            !$refund->customer_confirmed_at ||
                            (int) $refund->customer_confirmed_by !== (int) $booking->user_id
                        ) {
                            return [
                                'error' => "Booking #{$booking->id} refund has not been confirmed by its customer.",
                            ];
                        }
                    } elseif ($refund) {
                        return [
                            'error' => "Booking #{$booking->id} has a refund record but no approved payment.",
                        ];
                    }
                }

                // All active appointments must be cancelled by Admin.
                if ($appointments->contains(fn ($appointment) =>
                    in_array($appointment->status, ['pending', 'approved'], true)
                )) {
                    return [
                        'error' => 'Cancel all pending or approved appointments before archiving this property.',
                    ];
                }

                // Soft delete only. Keep images and all historical records.
                $lockedProperty->delete();

                return [
                    'success' => true,
                    'deleted_at' => $lockedProperty->deleted_at?->toISOString(),
                ];
            });

            if (isset($result['error'])) {
                return response()->json([
                    'message' => $result['error'],
                ], 409);
            }

            return response()->json([
                'message' => 'Property archived successfully. Historical records and images have been preserved.',
                'property_id' => $property->id,
                'deleted_at' => $result['deleted_at'],
            ]);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json([
                'message' => 'The property could not be archived because of a database constraint. No historical records were deleted.',
            ], 409);
        }
    }
}
