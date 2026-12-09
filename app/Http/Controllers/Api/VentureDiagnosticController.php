<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmailTemplate;
use App\Models\VentureDiagnostic;
use App\Services\AcknowledgementEmailService;
use App\Services\CaseDiscoveryService;
use App\Services\CaseReferenceService;
use App\Services\CaseVerificationService;
use App\Services\FormDraftService;
use App\Services\TeamNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class VentureDiagnosticController extends Controller
{
    public function __construct(
        public AcknowledgementEmailService $acknowledgementEmailService,
        public TeamNotificationService $teamNotificationService,
        public CaseVerificationService $caseVerificationService,
        public CaseDiscoveryService $caseDiscoveryService,
        public CaseReferenceService $caseReferenceService,
        public FormDraftService $formDraftService,
    ) {}

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            // Intake metadata
            'intake_type' => 'required|string|max:255',
            'full_name' => 'required|string|max:255',
            'email' => 'required|email|max:255',
            'location' => 'required|string|max:255',
            'organization_name' => 'nullable|string|max:255',
            'organization_type' => 'nullable|string|max:255',
            'role_title' => 'nullable|string|max:255',

            // Section A
            'venture_name' => 'required|string|max:255',
            'industry_category' => 'required|string|max:255',
            'venture_description' => 'required|string',

            // Section B
            'what_is_sold' => 'required|string',
            'primary_customer_type' => 'required|string',
            'core_value_proposition' => 'required|string',

            // Section C
            'revenue_model' => 'required|string',
            'pricing_logic' => 'required|string',
            'payment_flow' => 'required|string',
            'revenue_risk_carrier' => 'required|string',

            // Section D
            'delivery_process' => 'required|string',
            'who_performs_work' => 'required|string',
            'operational_dependencies' => 'required|string',
            'scale_bottleneck' => 'required|string',

            // Section E
            'claimed_bottlenecks' => 'required|string',
            'assets_ip_licenses' => 'nullable|string',
            'competitive_positioning' => 'required|string',

            // Section F
            'growth_mechanism' => 'required|string',
            'founder_role' => 'required|string',
            'replaceability_assumptions' => 'required|string',

            // Section G
            'customer_awareness' => 'required|string',
            'demand_origin' => 'required|string',
            'demand_responsibility' => 'required|string',
            'demand_ownership' => 'required|string',
            'underperformance_impact' => 'required|string',
            'new_seller_benefits' => 'required|string',
            'demand_dynamics' => 'required|string',

            // Section H
            'capital_intensity' => 'required|string',
            'regulatory_constraints' => 'required|string',
            'known_risks' => 'required|string',

            // Section I
            'additional_context' => 'nullable|string',
            'known_unknowns' => 'nullable|string',
            'declared_exclusions' => 'required|string',

            // Budget & Timeline
            'budget_range' => 'required|string|max:255',
            'timeline' => 'required|string|max:255',
            'proof_links' => 'nullable|array',
            'proof_links.*' => 'url',
            'sensitive_info_warning' => 'boolean',

            // Consents
            'consent_packet_only' => 'required|accepted',
            'consent_no_trade_secrets' => 'required|accepted',
            'consent_diagnosis_outcomes' => 'required|accepted',

            // Case linkage & intake assistance
            'case_reference' => 'nullable|string|max:60',
            'continuation_token' => 'nullable|string|max:120',
            'operator_assisted' => 'sometimes|boolean',
            'assisted_intake_key' => 'sometimes|string',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $diagnostic = VentureDiagnostic::create($validator->validated());
        $diagnostic->forceFill([
            'case_reference' => $this->resolveCaseReference($request, $diagnostic),
            'operator_assisted' => $this->isOperatorAssisted($request),
        ])->save();

        $this->formDraftService->completeForSubmission(
            $diagnostic->email,
            'venture_diagnostic',
            [$this->requestedCaseReference($request), $diagnostic->case_reference],
        );

        $reference = $diagnostic->reference;

        $continuationToken = $this->caseVerificationService->issue($diagnostic->email, notify: false);

        $this->acknowledgementEmailService->send(
            EmailTemplate::VENTURE_DIAGNOSTIC_ACKNOWLEDGEMENT,
            $diagnostic->email,
            [
                'name' => $diagnostic->full_name,
                'reference' => $reference,
                'venture_name' => $diagnostic->venture_name,
                'intake_type' => $diagnostic->intake_type,
                'submitted_at' => $diagnostic->created_at->toDayDateTimeString(),
                'app_name' => config('app.name'),
            ],
        );

        $this->teamNotificationService->notify(
            'New Venture Diagnostic submission ('.$reference.')',
            $this->teamNotificationMessage($reference, $diagnostic),
        );

        return response()->json([
            'success' => true,
            'message' => 'Venture diagnostic submitted successfully',
            'data' => [
                'id' => $diagnostic->id,
                'reference' => $reference,
                'case_reference' => $diagnostic->case_reference,
                'continuation_token' => $continuationToken,
            ],
        ], 201);
    }

    /**
     * Resolve the case reference for the diagnostic.
     *
     * The supplied case reference is only honoured when it is backed by a
     * usable continuation token that verifies ownership of that undertaking for
     * the submitted email address. An authorized operator-assisted submission
     * (valid assisted intake key) is trusted to supply it directly. Otherwise a
     * new, service-neutral case reference is minted for the undertaking.
     */
    private function resolveCaseReference(Request $request, VentureDiagnostic $diagnostic): ?string
    {
        $candidate = $this->requestedCaseReference($request);

        if ($candidate === null) {
            return $this->caseReferenceService->mint();
        }

        if ($this->isOperatorAssisted($request)) {
            return $candidate;
        }

        if (! $this->verifiedForCase($request, $diagnostic->email, $candidate)) {
            return $this->caseReferenceService->mint();
        }

        return $candidate;
    }

    /**
     * The case reference the client asked to attach to, before verification.
     */
    private function requestedCaseReference(Request $request): ?string
    {
        $candidate = strtoupper(trim((string) ($request->input('case_reference') ?? '')));

        return $candidate === '' ? null : $candidate;
    }

    /**
     * Confirm the supplied continuation token verifies ownership of the case
     * for the submitted email address AND that the venture identity matches.
     */
    private function verifiedForCase(Request $request, ?string $email, string $caseReference): bool
    {
        $token = (string) $request->input('continuation_token', '');
        $verification = $this->caseVerificationService->inspect($token)['verification'];

        if (! $verification) {
            return false;
        }

        $submittedEmail = strtolower(trim((string) $email));

        if ($submittedEmail === '' || strtolower($verification->email) !== $submittedEmail) {
            return false;
        }

        $cases = $this->caseDiscoveryService->forEmail($verification->email);
        $targetCase = collect($cases)->firstWhere('case_reference', $caseReference);

        if (! $targetCase) {
            return false;
        }

        // Verify the venture identity matches the existing case.
        // Each distinct venture must have its own unique case reference.
        $submittedVentureName = $request->input('venture_name');
        $existingVentureNames = $this->extractVentureNamesFromCase($targetCase);

        // If the submitted venture name is null, we can't verify - allow linkage
        if ($submittedVentureName === null) {
            return true;
        }

        // If there are no existing venture names for this case, allow linkage
        // (this handles the first submission for a case that didn't have a venture name)
        if (empty($existingVentureNames)) {
            return true;
        }

        // Otherwise, require the venture name to match an existing one
        if (! $this->ventureNamesMatch($submittedVentureName, $existingVentureNames)) {
            return false;
        }

        return true;
    }

    /**
     * Extract all venture/undertaking names from a case's services.
     *
     * @param  array<string, mixed>  $case
     * @return array<int, string>
     */
    private function extractVentureNamesFromCase(array $case): array
    {
        $names = [];

        foreach ($case['services'] ?? [] as $service) {
            // The display_name is derived from venture_name/undertaking_name
            if (! empty($case['display_name'])) {
                $names[] = $case['display_name'];
            }
        }

        return array_unique(array_filter($names, fn ($n) => $n !== ''));
    }

    /**
     * Check if the submitted venture name matches any existing venture name for the case.
     * Uses case-insensitive comparison with whitespace normalization.
     */
    private function ventureNamesMatch(string $submitted, array $existing): bool
    {
        $normalizedSubmitted = strtolower(preg_replace('/\s+/', ' ', trim($submitted)));

        foreach ($existing as $existingName) {
            $normalizedExisting = strtolower(preg_replace('/\s+/', ' ', trim($existingName)));

            if ($normalizedSubmitted === $normalizedExisting) {
                return true;
            }
        }

        return false;
    }

    private function isOperatorAssisted(Request $request): bool
    {
        if (! $request->boolean('operator_assisted')) {
            return false;
        }

        $key = (string) config('nezvip.assisted_intake_key');

        if ($key === '') {
            return false;
        }

        return hash_equals($key, (string) $request->input('assisted_intake_key', ''));
    }

    private function teamNotificationMessage(string $reference, VentureDiagnostic $diagnostic): string
    {
        return implode("\n", [
            'VENTURE DIAGNOSTIC',
            'Reference: '.$reference,
            'Name: '.$diagnostic->full_name,
            'Email: '.$diagnostic->email,
            'Venture: '.$diagnostic->venture_name,
            '',
            'A new diagnostic is awaiting review in the admin diagnostics area.',
        ]);
    }
}
