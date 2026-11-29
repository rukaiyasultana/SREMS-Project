<?php

namespace App\Http\Controllers;

use App\Models\Property;
use App\Services\FinancialCalculationService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PropertyRecommendationController extends Controller
{
    public function recommend(Request $request)
    {
        $user = $request->user();

        if (!$user || $user->role !== 'user') {
            return response()->json([
                'message' => 'Only customers can access property recommendations.',
            ], 403);
        }

        $validated = $request->validate([
            'property_type' => [
                'nullable',
                'string',
                Rule::in([
                    'apartment', 'flat', 'house', 'land',
                    'commercial', 'office', 'shop', 'other',
                ]),
            ],
            'budget_max' => ['nullable', 'numeric', 'min:1'],
            'location' => ['required', 'string', 'max:150'],
            'min_size_sqft' => ['nullable', 'numeric', 'min:1'],
        ]);

        $criteria = array_filter(
            $validated,
            fn ($value) => $value !== null && $value !== ''
        );

        $preferredArea = mb_strtolower(
            trim(explode(',', $validated['location'], 2)[0])
        );

        $properties = Property::query()
            ->where('status', 'available')
            ->whereRaw(
                "LOWER(TRIM(CASE
                    WHEN INSTR(location, ',') > 0
                    THEN SUBSTR(location, 1, INSTR(location, ',') - 1)
                    ELSE location
                END)) = ?",
                [$preferredArea]
            )
            ->whereDoesntHave('bookings', function ($query) use ($user) {
                $query->where('user_id', $user->id)
                    ->whereIn('status', ['pending', 'approved']);
            })
            ->with('images')
            ->get();

        $weights = [
            'property_type' => 40,
            'budget_max' => 30,
            'location' => 20,
            'min_size_sqft' => 10,
        ];

        $activeWeight = collect(array_keys($criteria))
            ->sum(fn ($key) => $weights[$key] ?? 0);

        $recommendations = $properties->map(function ($property) use (
            $criteria,
            $weights,
            $activeWeight
        ) {
            $score = 0;
            $reasons = [];

            if (isset($criteria['property_type'])) {
                if ($property->property_type === $criteria['property_type']) {
                    $score += $weights['property_type'];
                    $reasons[] = 'Matches your preferred property type';
                }
            }

            if (isset($criteria['budget_max'])) {
                if ((float) $property->price <= (float) $criteria['budget_max']) {
                    $score += $weights['budget_max'];
                    $reasons[] = 'Within your maximum budget';
                } else {
                    $reasons[] = 'Above your maximum budget';
                }
            }

            if (isset($criteria['location'])) {
                $preferredLocation = mb_strtolower(trim($criteria['location']));
                $propertyLocation = mb_strtolower($property->location ?? '');

                if (str_contains($propertyLocation, $preferredLocation)) {
                    $score += $weights['location'];
                    $reasons[] = 'Matches your preferred location';
                }
            }

            if (isset($criteria['min_size_sqft'])) {
                if (
                    $property->size_sqft !== null &&
                    (float) $property->size_sqft >= (float) $criteria['min_size_sqft']
                ) {
                    $score += $weights['min_size_sqft'];
                    $reasons[] = 'Meets your minimum size requirement';
                }
            }

            if ($activeWeight === 0) {
                $matchScore = 100;
                $reasons[] = 'Currently available property';
            } else {
                $matchScore = (int) round(($score / $activeWeight) * 100);
            }

            $property->setAttribute('match_score', $matchScore);
            $property->setAttribute('match_reasons', $reasons);

            return $property;
        });

        $recommendations = $recommendations
            ->sort(function ($a, $b) {
                $scoreComparison = $b->match_score <=> $a->match_score;

                if ($scoreComparison !== 0) {
                    return $scoreComparison;
                }

                return (float) $a->price <=> (float) $b->price;
            })
            ->take(10)
            ->values();

        return response()->json([
            'message' => 'Property recommendations generated successfully.',
            'criteria' => $validated,
            'total_available' => $properties->count(),
            'recommendations' => $recommendations,
        ]);
    }

    public function assess(
        Request $request,
        FinancialCalculationService $financialService
    ) {
        $user = $request->user();

        if (!$user || $user->role !== 'user') {
            return response()->json([
                'message' => 'Only customers can access the AI Financial Advisor.',
            ], 403);
        }

        $validated = $request->validate([
            'monthly_income' => ['required', 'numeric', 'min:0.01'],
            'current_savings' => ['required', 'numeric', 'min:0'],
            'daily_expenses' => ['required', 'numeric', 'min:0'],
            'other_monthly_expenses' => ['required', 'numeric', 'min:0'],
            'has_existing_loan' => ['required', Rule::in(['yes', 'no'])],
            'existing_loan_balance' => ['required', 'numeric', 'min:0'],
            'monthly_loan_installment' => ['required', 'numeric', 'min:0'],
            'available_down_payment' => ['required', 'numeric', 'min:0'],
            'preferred_location' => ['required', 'string', 'max:150'],
            'property_type' => [
                'required',
                Rule::in(['apartment', 'flat', 'house', 'any']),
            ],
            'required_size_sqft' => ['required', 'numeric', 'min:1'],
            'bedrooms' => ['required', 'integer', 'min:1', 'max:5'],
            'maximum_budget' => ['required', 'numeric', 'min:1'],
            'preferred_features' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validated['has_existing_loan'] === 'no') {
            $validated['existing_loan_balance'] = 0;
            $validated['monthly_loan_installment'] = 0;
        }

        $preferredArea = mb_strtolower(
            trim(explode(',', $validated['preferred_location'], 2)[0])
        );

        if ($preferredArea === '') {
            return response()->json([
                'message' => 'Please provide a valid preferred area.',
            ], 422);
        }

        // The baseline calculation is independent of any particular property.
        $baseline = $financialService->evaluate($validated, 1, 12);

        $query = Property::query()
            ->where('status', 'available')
            ->whereRaw(
                "LOWER(TRIM(CASE
                    WHEN INSTR(location, ',') > 0
                    THEN SUBSTR(location, 1, INSTR(location, ',') - 1)
                    ELSE location
                END)) = ?",
                [$preferredArea]
            )
            ->where('price', '<=', $validated['maximum_budget'])
            ->where('size_sqft', '>=', $validated['required_size_sqft'])
            ->where('bedrooms', '>=', $validated['bedrooms'])
            ->whereDoesntHave('bookings', function ($bookingQuery) {
                $bookingQuery->whereIn('status', ['pending', 'approved']);
            });

        if ($validated['property_type'] !== 'any') {
            $query->where('property_type', $validated['property_type']);
        }

        $properties = $query->with('images')->get();

        $recommendations = [];
        $downPaymentSuggestions = [];
        $missingPaymentTerms = 0;
        $insufficientDownPayment = 0;
        $unaffordableCount = 0;

        foreach ($properties as $property) {
            $price = (float) $property->price;

            $propertyDownPaymentPercentage = $property->min_down_payment_percentage;

            $approvedMonths = $property->approved_installment_months;

            // Missing or invalid project terms must never be guessed.
            if (
                $propertyDownPaymentPercentage === null ||
                $approvedMonths === null ||
                (float) $propertyDownPaymentPercentage < 60 ||
                (float) $propertyDownPaymentPercentage > 100 ||
                (int) $approvedMonths < 1 ||
                (int) $approvedMonths > 12
            ) {
                $missingPaymentTerms++;
                continue;
            }

            $minimumPercentage = max(
                60.0,
                (float) $propertyDownPaymentPercentage
            );

            $maximumApprovedMonths = (int) $approvedMonths;

            $minimumDownPayment = $price * ($minimumPercentage / 100);

            $customerAvailableDownPayment = (float) $validated['available_down_payment'];


            $maxAffordableMonthly = (float) $baseline['max_affordable_monthly_installment'];

            if (
                (float) $baseline['disposable_income'] <= 0 ||
                $maxAffordableMonthly <= 0
            ) {
                $unaffordableCount++;
                continue;
            }

            // Calculate the minimum amount needed to keep installments
            // within the customer's affordability and project-approved term.
            $maximumAffordableRemainingBalance =
                $maxAffordableMonthly * $maximumApprovedMonths;

            $requiredDownPayment = max(
                $minimumDownPayment,
                $price - $maximumAffordableRemainingBalance
            );

            if ($requiredDownPayment > $customerAvailableDownPayment) {
                $insufficientDownPayment++;

                $suggestedRemainingBalance = max(
                    0,
                    $price - $requiredDownPayment
                );

                $suggestedMonths = max(
                    1,
                    (int) ceil(
                        $suggestedRemainingBalance / $maxAffordableMonthly
                    )
                );

                if ($suggestedMonths <= $maximumApprovedMonths) {
                    $property->setAttribute(
                        'suggested_required_down_payment',
                        round($requiredDownPayment, 2)
                    );

                    $property->setAttribute(
                        'customer_available_down_payment',
                        round($customerAvailableDownPayment, 2)
                    );

                    $property->setAttribute(
                        'additional_down_payment_needed',
                        round(
                            $requiredDownPayment - $customerAvailableDownPayment,
                            2
                        )
                    );

                    $property->setAttribute(
                        'suggested_remaining_balance',
                        round($suggestedRemainingBalance, 2)
                    );

                    $property->setAttribute(
                        'suggested_installment_months',
                        $suggestedMonths
                    );

                    $property->setAttribute(
                        'suggested_monthly_installment',
                        round(
                            $suggestedRemainingBalance / $suggestedMonths,
                            2
                        )
                    );

                    $downPaymentSuggestions[] = $property;
                }

                continue;
            }

            $remainingBalance = max(0, $price - $requiredDownPayment);

            // Use the shortest feasible duration with the required down payment.
            $recommendedMonths = max(
                1,
                (int) ceil($remainingBalance / $maxAffordableMonthly)
            );

            if ($recommendedMonths > $maximumApprovedMonths) {
                $unaffordableCount++;
                continue;
            }

            $financialResult = $financialService->evaluate(
                $validated,
                $price,
                $recommendedMonths,
                $minimumPercentage,
                $requiredDownPayment
            );

            if (!$financialResult['affordable']) {
                $unaffordableCount++;
                continue;
            }

            $reasons = [
                'Located in your selected area',
                'Within your maximum property budget',
                'Meets your required size and bedroom count',
                'Meets the verified minimum down payment requirement',
                'Monthly installment is within your affordability limit',
            ];

            if ($validated['property_type'] !== 'any') {
                $reasons[] = 'Matches your selected property type';
            }

            $property->setAttribute('match_score', 100);
            $property->setAttribute('match_reasons', $reasons);
            $property->setAttribute('financial_analysis', $financialResult);
            $property->setAttribute('recommended_installment_months', $recommendedMonths);
            $property->setAttribute('recommended_monthly_installment', $financialResult['monthly_installment']);
            $property->setAttribute('required_down_payment', $requiredDownPayment);

            $recommendations[] = $property;
        }

        usort($recommendations, function ($a, $b) {
            $monthlyComparison =
                $a->recommended_monthly_installment
                <=> $b->recommended_monthly_installment;

            if ($monthlyComparison !== 0) {
                return $monthlyComparison;
            }

            return (float) $a->price <=> (float) $b->price;
        });

        $recommendations = array_slice($recommendations, 0, 10);

        usort($downPaymentSuggestions, function ($a, $b) {
            $additionalComparison =
                $a->additional_down_payment_needed
                <=> $b->additional_down_payment_needed;

            if ($additionalComparison !== 0) {
                return $additionalComparison;
            }

            return (float) $a->price <=> (float) $b->price;
        });

        $downPaymentSuggestions = count($recommendations) === 0
            ? array_slice($downPaymentSuggestions, 0, 10)
            : [];

        return response()->json([
            'message' => count($recommendations) > 0
                ? 'Your financial assessment and property recommendations are ready.'
                : (count($downPaymentSuggestions) > 0
                    ? 'No property currently fits your available down payment. Review the additional down payment needed for matching properties.'
                    : 'No financially suitable property was found in your selected area.'),
            'financial_summary' => [
                'monthly_income' => $baseline['monthly_income'],
                'current_savings' => $baseline['current_savings'],
                'monthly_living_expenses' => $baseline['monthly_living_expenses'],
                'existing_loan_balance' => $baseline['existing_loan_balance'],
                'existing_loan_installment' => $baseline['existing_loan_installment'],
                'disposable_income' => $baseline['disposable_income'],
                'max_affordable_monthly_installment' => $baseline['max_affordable_monthly_installment'],
                'available_down_payment' => $baseline['available_down_payment'],
            ],
            'criteria' => [
                'preferred_location' => $validated['preferred_location'],
                'property_type' => $validated['property_type'],
                'required_size_sqft' => $validated['required_size_sqft'],
                'bedrooms' => $validated['bedrooms'],
                'maximum_budget' => $validated['maximum_budget'],
            ],
            'counts' => [
                'area_and_requirement_matches' => $properties->count(),
                'recommended' => count($recommendations),
                'missing_or_unverified_payment_terms' => $missingPaymentTerms,
                'insufficient_down_payment' => $insufficientDownPayment,
                'monthly_installment_unaffordable' => $unaffordableCount,
            ],
            'recommendations' => $recommendations,
            'down_payment_suggestions' => $downPaymentSuggestions,
        ]);
    }
}
