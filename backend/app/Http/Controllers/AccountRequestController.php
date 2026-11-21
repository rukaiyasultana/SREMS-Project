<?php

namespace App\Http\Controllers;

use App\Models\AccountRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class AccountRequestController extends Controller
{
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                Rule::unique('account_requests', 'email')
                    ->where(fn ($query) => $query->where('status', 'pending')),
            ],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:1000'],
            'message' => ['nullable', 'string', 'max:2000'],
        ]);

        $accountRequest = AccountRequest::create($validated);

        return response()->json([
            'message' => 'Your account request has been submitted successfully. Please wait for Admin review.',
            'request_id' => $accountRequest->id,
        ], 201);
    }

    public function adminIndex(Request $request)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can manage account requests.',
            ], 403);
        }

        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'approved', 'rejected'])],
        ]);

        $query = AccountRequest::with('reviewer:id,name')
            ->latest();

        if (!empty($validated['status'])) {
            $query->where('status', $validated['status']);
        }

        return response()->json($query->paginate(15));
    }

    public function adminShow(Request $request, AccountRequest $accountRequest)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can view account requests.',
            ], 403);
        }

        return response()->json([
            'account_request' => $accountRequest->load([
                'reviewer:id,name',
                'approvedUser:id,name,email,role',
            ]),
        ]);
    }

    public function approve(Request $request, AccountRequest $accountRequest)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can approve account requests.',
            ], 403);
        }

        $approvedRequest = DB::transaction(function () use ($request, $accountRequest) {
            $lockedRequest = AccountRequest::whereKey($accountRequest->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedRequest->status !== 'pending') {
                throw ValidationException::withMessages([
                    'status' => 'This account request has already been reviewed.',
                ]);
            }

            $lockedRequest->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'approved_user_id' => null,
                'reviewed_at' => now(),
            ]);

            return $lockedRequest->fresh([
                'reviewer:id,name',
                'approvedUser:id,name,email,role',
            ]);
        });

        return response()->json([
            'message' => 'Account request approved successfully. Customer account creation and login information must be handled manually by Admin.',
            'account_request' => $approvedRequest,
        ], 200);
    }
    public function reject(Request $request, AccountRequest $accountRequest)
    {
        if (!$this->isAdmin($request)) {
            return response()->json([
                'message' => 'Only Admin can reject account requests.',
            ], 403);
        }

        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($accountRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'status' => 'This account request has already been reviewed.',
            ]);
        }

        $accountRequest->update([
            'status' => 'rejected',
            'admin_notes' => $validated['admin_notes'] ?? null,
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);

        return response()->json([
            'message' => 'Account request rejected successfully.',
            'account_request' => $accountRequest->fresh(),
        ]);
    }

    private function isAdmin(Request $request): bool
    {
        return strtolower((string) $request->user()?->role) === 'admin';
    }
}