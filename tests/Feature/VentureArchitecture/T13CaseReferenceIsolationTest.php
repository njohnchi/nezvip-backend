<?php

use App\Models\FormSubmission;
use Illuminate\Support\Facades\Mail;

/**
 * Build a valid venture architecture request payload.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ventureArchitecturePayloadT13(array $overrides = []): array
{
    return array_merge([
        'form_type' => 'venture_architecture_request',
        'data' => [
            'full_name' => 'Jane Founder',
            'email' => 'founder@example.com',
            'organization' => 'Acme Corp',
            'undertaking_name' => 'Alpha Venture',
            'architecture_entry_path' => 'STANDALONE',
            'architecture_request_type' => 'FULL_MASTER',
            'undertaking_context' => 'A venture being explored.',
            'scope_description' => 'Complete architecture design work.',
            'expected_architecture_outcome' => 'Operational clarity and venture intelligence.',
            'authority_to_submit' => true,
        ],
    ], $overrides);
}

it('prevents a different undertaking from using an existing case reference with a valid continuation token', function () {
    Mail::fake();

    // Arrange: First submission creates a new undertaking with its own case reference.
    $first = $this->postJson('/api/v1/form-submission', ventureArchitecturePayloadT13([
        'data' => array_merge(ventureArchitecturePayloadT13()['data'], [
            'undertaking_name' => 'AGRIRITHM™',
        ]),
    ]))->assertCreated()->assertJsonPath('success', true);

    $firstCaseReference = $first->json('data.case_reference');
    $firstSubmissionReference = $first->json('data.submission_reference');
    $continuationToken = $first->json('data.continuation_token');

    expect($firstCaseReference)->toStartWith('CASE-');
    expect($firstSubmissionReference)->toStartWith('VA-');
    expect($continuationToken)->toBeString()->not->toBeEmpty();

    // Act: Second submission with a DIFFERENT undertaking name but SAME email,
    // providing the case reference and continuation token from the first submission.
    // This simulates the bug where VD-000005 (AGRIRITHM™) and VD-000006 (KWALELA™)
    // both ended up with CASE-000011.
    $second = $this->postJson('/api/v1/form-submission', ventureArchitecturePayloadT13([
        'case_reference' => $firstCaseReference,
        'continuation_token' => $continuationToken,
        'data' => array_merge(ventureArchitecturePayloadT13()['data'], [
            'undertaking_name' => 'KWALELA™',
        ]),
    ]))->assertCreated();

    // Assert: The second submission should get a NEW case reference, not reuse the first one.
    $secondCaseReference = $second->json('data.case_reference');
    $secondSubmissionReference = $second->json('data.submission_reference');

    expect($secondCaseReference)->toStartWith('CASE-');
    expect($secondCaseReference)->not->toBe($firstCaseReference);
    expect($secondSubmissionReference)->toStartWith('VA-');
    expect($secondSubmissionReference)->not->toBe($firstSubmissionReference);

    // Both submissions should exist independently in the database.
    expect(FormSubmission::query()->where('form_type', 'venture_architecture_request')->count())->toBe(2);

    // The first submission should retain its original case reference.
    $firstSubmission = FormSubmission::query()->where('data->undertaking_name', 'AGRIRITHM™')->firstOrFail();
    expect($firstSubmission->case_reference)->toBe($firstCaseReference);

    // The second submission should have its own unique case reference.
    $secondSubmission = FormSubmission::query()->where('data->undertaking_name', 'KWALELA™')->firstOrFail();
    expect($secondSubmission->case_reference)->toBe($secondCaseReference);
    expect($secondSubmission->case_reference)->not->toBe($firstCaseReference);
});

it('allows the same undertaking to continue using its case reference with a valid continuation token', function () {
    Mail::fake();

    // Arrange: First submission creates the undertaking.
    $first = $this->postJson('/api/v1/form-submission', ventureArchitecturePayloadT13([
        'data' => array_merge(ventureArchitecturePayloadT13()['data'], [
            'undertaking_name' => 'AGRIRITHM™',
        ]),
    ]))->assertCreated()->assertJsonPath('success', true);

    $originalCaseReference = $first->json('data.case_reference');
    $originalSubmissionReference = $first->json('data.submission_reference');
    $continuationToken = $first->json('data.continuation_token');

    // Act: Submit again with the SAME undertaking name, case reference, and valid continuation token.
    $second = $this->postJson('/api/v1/form-submission', ventureArchitecturePayloadT13([
        'case_reference' => $originalCaseReference,
        'continuation_token' => $continuationToken,
        'data' => array_merge(ventureArchitecturePayloadT13()['data'], [
            'undertaking_name' => 'AGRIRITHM™',
        ]),
    ]))->assertCreated()->assertJsonPath('success', true);

    // Assert: Case reference is retained (same undertaking), submission reference is new.
    expect($second->json('data.case_reference'))->toBe($originalCaseReference);
    expect($second->json('data.submission_reference'))->not->toBe($originalSubmissionReference);
    expect($second->json('data.submission_reference'))->toStartWith('VA-');
});
