<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\VentureArchitectureRequestRequest;
use App\Models\EmailTemplate;
use App\Models\FormSubmission;
use App\Services\AcknowledgementEmailService;
use App\Services\CaseDiscoveryService;
use App\Services\CaseReferenceService;
use App\Services\CaseVerificationService;
use App\Services\FormDraftService;
use App\Services\TeamNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FormSubmissionController extends Controller
{
    public function __construct(
        public AcknowledgementEmailService $acknowledgementEmailService,
        public TeamNotificationService $teamNotificationService,
        public CaseVerificationService $caseVerificationService,
        public CaseDiscoveryService $caseDiscoveryService,
        public CaseReferenceService $caseReferenceService,
        public FormDraftService $formDraftService,
    ) {}

    private function getValidationRules(string $formType): array
    {
        $rules = [
            'form_type' => 'required|string',
        ];

        switch ($formType) {
            case 'scope_review':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.venture_name' => 'required|string|max:255',
                    'data.venture_summary' => 'required|string',
                    'data.scope_questions' => 'required|string',
                ]);

            case 'venture_deconstruction':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.venture_description' => 'required|string',
                    'data.value_claim' => 'required|string',
                    'data.current_uncertainty' => 'required|string',
                    'data.target_market' => 'required|string|max:255',
                    'data.additional_context' => 'nullable|string',
                ]);

            case 'venture_orientation':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.venture_name' => 'required|string|max:255',
                    'data.venture_summary' => 'required|string',
                    'data.scope_questions' => 'required|string',
                ]);

            case 'venture_synthesis':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.venture_name' => 'required|string|max:255',
                    'data.category' => 'required|string|max:255',
                    'data.venture_description' => 'required|string',
                    'data.target_market' => 'required|string|max:255',
                    'data.offering' => 'required|string',
                    'data.economic_actor' => 'required|string',
                    'data.value_claim' => 'required|string',
                    'data.revenue_model' => 'required|string',
                    'data.pricing_logic' => 'required|string',
                    'data.delivery_process' => 'required|string',
                    'data.roles_dependencies' => 'required|string',
                    'data.control_points' => 'required|string',
                    'data.growth_mechanism' => 'required|string',
                    'data.founder_dependence' => 'required|string',
                    'data.demand_origin' => 'required|string',
                    'data.constraints' => 'required|string',
                    'data.proof_links' => 'nullable|string',
                    'data.unresolved_items' => 'nullable|string',
                    'data.confirm_factual' => 'required|boolean',
                ]);

            case 'venture_architecture_request':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.organization' => 'nullable|string|max:255',
                    'data.undertaking_name' => 'required|string|max:255',
                    'data.architecture_entry_path' => 'required|string|in:STANDALONE,DIAGNOSTIC_LED,UNDETERMINED',
                    'data.architecture_request_type' => 'required|string|in:FULL_MASTER,SPECIFIC_SPECIALIST,RE_ARCHITECTURE,NEW_PROJECT,UNDETERMINED_SCOPE',
                    'data.undertaking_context' => 'required|string',
                    'data.scope_description' => 'required|string',
                    'data.expected_architecture_outcome' => 'required|string',
                    'data.known_constraints_requirements' => 'nullable|string',
                    'data.supporting_documents_links' => 'nullable',
                    'data.diagnostic_reference' => 'nullable|string|max:255',
                    'data.notes' => 'nullable|string',
                    'data.authority_to_submit' => 'required|boolean',
                ]);

            case 'program_brief_request':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.organization' => 'nullable|string|max:255',
                    'data.program_interest' => 'required|string|max:255',
                    'data.venture_context' => 'required|string',
                    'data.objectives' => 'required|string',
                    'data.timeline' => 'required|string|max:255',
                    'data.diagnostic_status' => 'nullable|string|max:255',
                    'data.notes' => 'nullable|string',
                ]);

            case 'retainer_request':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.organization' => 'nullable|string|max:255',
                    'data.retainer_type' => 'required|string|max:255',
                    'data.venture_context' => 'required|string',
                    'data.scope_description' => 'required|string',
                    'data.duration' => 'required|string|max:255',
                    'data.diagnostic_reference' => 'nullable|string|max:255',
                    'data.notes' => 'nullable|string',
                ]);

            case 'institutional_brief':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.institution_name' => 'required|string|max:255',
                    'data.institution_type' => 'required|string',
                    'data.country' => 'required|string|max:255',
                    'data.objective' => 'required|string',
                    'data.desired_outcomes' => 'required|string',
                    'data.timeline' => 'required|string',
                    'data.budget_range' => 'required|string',
                    'data.notes' => 'nullable|string',
                ]);

            case 'licensing_review':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.organization_name' => 'required|string|max:255',
                    'data.deployment_scope' => 'required|string',
                    'data.sector' => 'required|string',
                    'data.geography' => 'required|string',
                    'data.timeline' => 'required|string',
                    'data.notes' => 'nullable|string',
                ]);

            case 'investor_brief':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.investor_type' => 'required|string',
                    'data.ticket_size_range' => 'required|string',
                    'data.geography' => 'required|string',
                    'data.investment_thesis' => 'required|string',
                    'data.timeline' => 'required|string',
                    'data.notes' => 'nullable|string',
                ]);

            case 'production_partner':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.company_name' => 'required|string|max:255',
                    'data.location' => 'required|string',
                    'data.capability_description' => 'required|string',
                    'data.capacity_volume' => 'required|string',
                    'data.certifications' => 'nullable|string',
                    'data.reference_links' => 'nullable|string',
                    'data.notes' => 'nullable|string',
                ]);

            case 'distribution_partner':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.company_name' => 'required|string|max:255',
                    'data.territory' => 'required|string',
                    'data.channels' => 'required|string',
                    'data.logistics_capability' => 'required|string',
                    'data.references' => 'nullable|string',
                    'data.notes' => 'nullable|string',
                ]);

            case 'insights_subscribe':
                return array_merge($rules, [
                    'data.email' => 'required|email|max:255',
                    'data.interest_tags' => 'nullable|array',
                ]);

            case 'insights_request_report':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.organization_name' => 'nullable|string|max:255',
                    'data.report_title' => 'required|string|max:255',
                ]);

            case 'media_inquiry':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.media_outlet' => 'required|string|max:255',
                    'data.inquiry_type' => 'required|string',
                    'data.message' => 'required|string',
                ]);

            case 'career_application':
                return array_merge($rules, [
                    'data.full_name' => 'required|string|max:255',
                    'data.email' => 'required|email|max:255',
                    'data.location' => 'required|string',
                    'data.role_applied_for' => 'required|string',
                    'data.relevant_experience' => 'required|string',
                    'data.profile_link' => 'required|url',
                ]);

            default:
                return $rules;
        }
    }

    public function store(Request $request)
    {
        $formType = $request->input('form_type');

        if ($formType === 'venture_architecture_request') {
            $formRequest = new VentureArchitectureRequestRequest;
            $rules = array_merge($formRequest->rules(), [
                'case_reference' => 'nullable|string|max:60',
                'continuation_token' => 'nullable|string|max:120',
                'operator_assisted' => 'sometimes|boolean',
                'assisted_intake_key' => 'sometimes|string',
            ]);
            $messages = $formRequest->messages();
        } else {
            $rules = array_merge($this->getValidationRules($formType), [
                'case_reference' => 'nullable|string|max:60',
                'continuation_token' => 'nullable|string|max:120',
                'operator_assisted' => 'sometimes|boolean',
                'assisted_intake_key' => 'sometimes|string',
            ]);
            $messages = [];
        }

        $validator = Validator::make($request->all(), $rules, $messages);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = (array) ($request->input('data', []) ?? []);

        // Laravel's ConvertEmptyStringsToNull middleware normalises an explicit
        // empty diagnostic reference to null. Recover the submitted empty value
        // so a standalone request preserves it verbatim in the stored payload.
        $rawPayload = json_decode($request->getContent(), true);
        if (
            is_array($rawPayload)
            && ($rawPayload['data']['diagnostic_reference'] ?? null) === ''
            && array_key_exists('diagnostic_reference', $data)
        ) {
            $data['diagnostic_reference'] = '';
        }

        // A diagnostic-led request must carry a reference when the field is
        // submitted, but an omitted optional field is still accepted.
        if (
            $formType === 'venture_architecture_request'
            && ($data['architecture_entry_path'] ?? null) === 'DIAGNOSTIC_LED'
            && array_key_exists('diagnostic_reference', $data)
            && trim((string) $data['diagnostic_reference']) === ''
        ) {
            return response()->json([
                'success' => false,
                'errors' => [
                    'data.diagnostic_reference' => [
                        'A diagnostic reference is required when the entry path is "Following NezVIP Diagnostic".',
                    ],
                ],
            ], 422);
        }

        if ($formType === 'venture_architecture_request') {
            $data = array_merge([
                'organization' => null,
                'known_constraints_requirements' => null,
                'supporting_documents_links' => null,
                'diagnostic_reference' => null,
                'notes' => null,
                'authority_to_submit' => false,
                'authority_to_submit_at' => null,
            ], $data);

            if (($data['authority_to_submit'] ?? false) === true && empty($data['authority_to_submit_at'])) {
                $data['authority_to_submit_at'] = now()->toIso8601String();
            }
        }

        $requestedCaseReference = $this->requestedCaseReference($request, $data);
        $resolvedCaseReference = $this->resolveCaseReference($request, $data);

        // Flag case linkage as unconfirmed when a reference was requested but not verified.
        // Undertakings are never auto-merged based on email/name/org matching.
        if ($requestedCaseReference !== null && $resolvedCaseReference === null) {
            $data['case_linkage_status'] = 'UNCONFIRMED';
        }

        // Processing states and all venture architecture form fields are stored
        // dynamically in the `data` JSON column, consistent with all other
        // service forms. No dedicated table columns are added.
        $data['request_status'] = 'RECEIVED';
        $data['engagement_authorization'] = 'NOT_VERIFIED';
        $data['diagnostic_authorization'] = $this->diagnosticAuthorizationFor($data);
        $data['processing_delivery_status'] = 'NOT_STARTED';

        $attributes = [
            'form_type' => $formType,
            'data' => $data,
            'case_reference' => $resolvedCaseReference,
            'operator_assisted' => $this->isOperatorAssisted($request),
        ];

        $submission = FormSubmission::create($attributes);

        if ($submission->case_reference === null) {
            $submission->update(['case_reference' => $this->caseReferenceService->mint()]);
        }

        if ($formType === 'venture_architecture_request') {
            $data['submission_reference'] = FormSubmission::prefixFor($formType).'-'.str_pad((string) $submission->id, 6, '0', STR_PAD_LEFT);
            $submission->update(['data' => $data]);
        }

        $reference = $submission->reference;

        $recipientEmail = (string) (($data['email'] ?? '') ?: '');

        $continuationToken = $recipientEmail !== ''
            ? $this->caseVerificationService->issue($recipientEmail, notify: false)
            : null;

        $this->formDraftService->completeForSubmission(
            $recipientEmail,
            $formType,
            [$requestedCaseReference, $submission->case_reference],
        );

        if ($recipientEmail !== '') {
            $this->acknowledgementEmailService->send(
                $this->acknowledgementTemplateFor($formType),
                $recipientEmail,
                [
                    'name' => (string) ($data['full_name'] ?? $recipientEmail),
                    'reference' => $reference,
                    'submitted_at' => $submission->created_at->toDayDateTimeString(),
                    'app_name' => config('app.name'),
                ],
            );
        }

        $this->teamNotificationService->notify(
            'New '.FormSubmission::labelFor($formType).' submission ('.$reference.')',
            $this->teamNotificationMessage(FormSubmission::labelFor($formType), $reference, $data),
        );

        return response()->json([
            'success' => true,
            'message' => $this->submissionMessage($formType),
            'data' => [
                'id' => $submission->id,
                'reference' => $reference,
                'case_reference' => $submission->case_reference,
                'submission_reference' => $data['submission_reference'] ?? null,
                'continuation_token' => $continuationToken,
            ],
        ], 201);
    }

    private function acknowledgementTemplateFor(string $formType): string
    {
        return match ($formType) {
            'venture_deconstruction' => EmailTemplate::VENTURE_DECONSTRUCTION_ACKNOWLEDGEMENT,
            'venture_synthesis' => EmailTemplate::VENTURE_SYNTHESIS_ACKNOWLEDGEMENT,
            default => EmailTemplate::FORM_SUBMISSION_ACKNOWLEDGEMENT,
        };
    }

    /**
     * Resolve the case reference for the submission.
     *
     * A client-supplied case reference is only trusted when it is backed by a
     * usable continuation token that verifies ownership of that undertaking for
     * the submitted email address. Otherwise it is ignored so a submission can
     * never be attached to another party's case by editing the request. An
     * authorized operator-assisted submission (valid assisted intake key) is
     * trusted to supply the case reference directly.
     */
    private function resolveCaseReference(Request $request, array $data): ?string
    {
        $candidate = $this->requestedCaseReference($request, $data);

        if ($candidate === null) {
            return null;
        }

        if ($this->isOperatorAssisted($request)) {
            return $candidate;
        }

        if (! $this->verifiedForCase($request, $data, $candidate)) {
            return null;
        }

        return $candidate;
    }

    /**
     * The case reference the client asked to attach to, before verification.
     *
     * @param  array<string, mixed>  $data
     */
    private function requestedCaseReference(Request $request, array $data): ?string
    {
        $candidate = (string) ($request->input('case_reference') ?? '')
            ?: (string) ($data['case_reference'] ?? '')
            ?: (string) ($data['diagnostic_reference'] ?? '')
            ?: (string) ($data['prior_reference'] ?? '');

        $candidate = strtoupper(trim($candidate));

        return $candidate === '' ? null : $candidate;
    }

    /**
     * Confirm the supplied continuation token verifies ownership of the case
     * for the submitted email address AND that the undertaking/venture identity matches.
     *
     * @param  array<string, mixed>  $data
     */
    private function verifiedForCase(Request $request, array $data, string $caseReference): bool
    {
        $token = (string) $request->input('continuation_token', '');
        $verification = $this->caseVerificationService->inspect($token)['verification'];

        if (! $verification) {
            return false;
        }

        $submittedEmail = strtolower(trim((string) ($data['email'] ?? '')));

        if ($submittedEmail === '' || strtolower($verification->email) !== $submittedEmail) {
            return false;
        }

        $cases = $this->caseDiscoveryService->forEmail($verification->email);
        $targetCase = collect($cases)->firstWhere('case_reference', $caseReference);

        if (! $targetCase) {
            return false;
        }

        // Verify the undertaking/venture identity matches the existing case.
        // Each distinct venture must have its own unique case reference.
        $formType = (string) $request->input('form_type', '');
        $submittedVentureName = $this->extractVentureName($data, $formType);
        $existingVentureNames = $this->extractVentureNamesFromCase($targetCase);

        // If the submitted venture name is null, we can't verify - allow linkage
        // (this handles cases where the form type doesn't have a venture name field)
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
     * Extract the venture/undertaking name from submission data based on form type.
     *
     * @param  array<string, mixed>  $data
     */
    private function extractVentureName(array $data, string $formType): ?string
    {
        // Venture Architecture Request uses 'undertaking_name'
        if ($formType === 'venture_architecture_request') {
            $name = $data['undertaking_name'] ?? $data['data']['undertaking_name'] ?? null;

            return $name ? trim((string) $name) : null;
        }

        // Other venture forms use 'venture_name'
        $name = $data['venture_name'] ?? $data['data']['venture_name'] ?? null;

        return $name ? trim((string) $name) : null;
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

        // Also check individual service references for venture names
        // This is a fallback - the display_name should capture it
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

    private function diagnosticAuthorizationFor(array $data): string
    {
        return (string) ($data['architecture_entry_path'] ?? '') === 'DIAGNOSTIC_LED'
            ? 'NOT_VERIFIED'
            : 'NOT_APPLICABLE';
    }

    private function submissionMessage(string $formType): string
    {
        return match ($formType) {
            'venture_architecture_request' => 'Your Venture Architecture request has been received. Your undertaking and request have been recorded. We will contact you if additional information is needed.',
            default => 'Form submitted successfully',
        };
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

    private function teamNotificationMessage(string $label, string $reference, array $data): string
    {
        $lines = [strtoupper($label), 'Reference: '.$reference];

        if (isset($data['full_name']) && $data['full_name'] !== '') {
            $lines[] = 'Name: '.$data['full_name'];
        }

        if (isset($data['email']) && $data['email'] !== '') {
            $lines[] = 'Email: '.$data['email'];
        }

        $link = (string) ($data['venture_name'] ?? $data['institution_name'] ?? $data['company_name'] ?? $data['organization_name'] ?? '');

        if ($link !== '') {
            $lines[] = 'Undertaking: '.$link;
        }

        $lines[] = '';
        $lines[] = 'A new submission is awaiting review in the admin submissions area.';

        return implode("\n", $lines);
    }
}
