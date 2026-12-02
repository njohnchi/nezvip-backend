<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FormSubmission;
use App\Services\CaseDiscoveryService;
use App\Services\ReusableFieldMapper;
use App\Services\SubmissionCopyExporter;
use Illuminate\Http\Request;

class FormSubmissionController extends Controller
{
    public function __construct(
        public CaseDiscoveryService $caseDiscoveryService,
        public ReusableFieldMapper $reusableFieldMapper,
        public SubmissionCopyExporter $copyExporter,
    ) {}

    public function index(Request $request)
    {
        $query = FormSubmission::with('reviewer')->latest();

        if ($request->has('form_type') && $request->form_type !== 'all') {
            $query->where('form_type', $request->form_type);
        }

        if ($request->has('status') && $request->status !== 'all') {
            $query->where('status', $request->status);
        }

        $submissions = $query->paginate(20);

        $formTypes = FormSubmission::select('form_type')
            ->distinct()
            ->pluck('form_type');

        return inertia('admin/submissions/Index', [
            'submissions' => $submissions,
            'formTypes' => $formTypes,
            'filters' => [
                'form_type' => $request->form_type ?? 'all',
                'status' => $request->status ?? 'all',
            ],
            'stats' => [
                'total' => FormSubmission::count(),
                'pending' => FormSubmission::where('status', 'pending')->count(),
                'reviewing' => FormSubmission::where('status', 'reviewing')->count(),
                'contacted' => FormSubmission::where('status', 'contacted')->count(),
                'closed' => FormSubmission::where('status', 'closed')->count(),
            ],
        ]);
    }

    public function show(FormSubmission $submission)
    {
        $submission->load('reviewer');

        $related = $submission->case_reference
            ? $this->caseDiscoveryService->relatedRecords($submission->case_reference, excludeSubmissionId: $submission->id)
            : [];

        $contradictions = $submission->case_reference
            ? $this->reusableFieldMapper->contradictionsForCaseReference($submission->case_reference)
            : [];

        $submissionData = (array) ($submission->data ?? []);

        // Ensure the admin payload exposes every Venture Architecture field so
        // the copy export can render NOT PROVIDED for omitted optional values.
        if ($submission->form_type === 'venture_architecture_request') {
            $submissionData = array_merge([
                'organization' => null,
                'known_constraints_requirements' => null,
                'supporting_documents_links' => null,
                'diagnostic_reference' => null,
                'notes' => null,
                'authority_to_submit' => null,
                'authority_to_submit_at' => null,
                'submission_reference' => null,
                'request_status' => null,
                'engagement_authorization' => null,
                'diagnostic_authorization' => null,
                'processing_delivery_status' => null,
            ], $submissionData);
        }

        $submissionReference = ($submissionData['submission_reference'] ?? null) ?: $submission->reference;

        $submissionPayload = array_merge($submission->toArray(), [
            'data' => $submissionData,
            'submission_reference' => $submissionReference,
            'request_status' => $submissionData['request_status'] ?? null,
            'engagement_authorization' => $submissionData['engagement_authorization'] ?? null,
            'diagnostic_authorization' => $submissionData['diagnostic_authorization'] ?? null,
            'processing_delivery_status' => $submissionData['processing_delivery_status'] ?? null,
            'authority_to_submit' => $submissionData['authority_to_submit'] ?? null,
            'authority_to_submit_at' => $submissionData['authority_to_submit_at'] ?? null,
        ]);

        return inertia('admin/submissions/Show', [
            'submission' => $submissionPayload,
            'submission_reference' => $submissionReference,
            'request_status' => $submissionData['request_status'] ?? null,
            'engagement_authorization' => $submissionData['engagement_authorization'] ?? null,
            'diagnostic_authorization' => $submissionData['diagnostic_authorization'] ?? null,
            'processing_delivery_status' => $submissionData['processing_delivery_status'] ?? null,
            'copy_text' => $this->copyExporter->forFormSubmission($submission, $related, $contradictions),
            'related' => $related,
            'contradictions' => $contradictions,
        ]);
    }

    public function update(Request $request, FormSubmission $submission)
    {
        $validated = $request->validate([
            'status' => 'required|in:pending,reviewing,contacted,rejected,closed',
            'admin_notes' => 'nullable|string',
        ]);

        $submission->update([
            ...$validated,
            'reviewed_at' => now(),
            'reviewed_by' => auth()->id(),
        ]);

        return redirect()->back()->with('success', 'Submission updated successfully');
    }

    public function destroy(FormSubmission $submission)
    {
        $submission->delete();

        return redirect()->route('admin.submissions.index')
            ->with('success', 'Submission deleted successfully');
    }
}
