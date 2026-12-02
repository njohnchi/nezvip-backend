<?php

use App\Mail\TemplateAcknowledgementMail;
use App\Models\Career;
use App\Models\EmailTemplate;
use Illuminate\Support\Facades\Mail;

it('sends acknowledgement email for general form submissions', function () {
    Mail::fake();

    $payload = [
        'form_type' => 'scope_review',
        'data' => [
            'full_name' => 'John Doe',
            'email' => 'john@example.com',
            'venture_name' => 'Growth Labs',
            'venture_summary' => 'A growing venture.',
            'scope_questions' => 'How do we improve distribution?',
        ],
    ];

    $this->postJson('/api/v1/form-submission', $payload)
        ->assertCreated()
        ->assertJsonPath('success', true);

    Mail::assertQueued(TemplateAcknowledgementMail::class, function (TemplateAcknowledgementMail $mail) {
        return $mail->hasTo('john@example.com');
    });
});

it('sends acknowledgement email for venture diagnostic submissions', function () {
    Mail::fake();

    $this->postJson('/api/v1/venture-diagnostic', ventureDiagnosticApiPayload())
        ->assertCreated()
        ->assertJsonPath('success', true);

    Mail::assertQueued(TemplateAcknowledgementMail::class, function (TemplateAcknowledgementMail $mail) {
        return $mail->hasTo('founder@example.com');
    });
});

it('sends acknowledgement email for career applications', function () {
    Mail::fake();

    $career = Career::factory()->active()->create();

    $this->postJson("/api/v1/careers/{$career->id}/apply", [
        'full_name' => 'Applicant Name',
        'email' => 'applicant@example.com',
        'location' => 'Lagos, Nigeria',
        'relevant_experience' => 'Five years of operational experience.',
        'profile_link' => 'https://linkedin.com/in/applicant',
    ])->assertCreated();

    Mail::assertQueued(TemplateAcknowledgementMail::class, function (TemplateAcknowledgementMail $mail) {
        return $mail->hasTo('applicant@example.com');
    });
});

it('does not send form acknowledgement when the template is inactive', function () {
    Mail::fake();

    config(['nezvip.team_notification_enabled' => false]);

    EmailTemplate::ensureDefaults();

    EmailTemplate::query()
        ->where('key', EmailTemplate::FORM_SUBMISSION_ACKNOWLEDGEMENT)
        ->update(['is_active' => false]);

    $payload = [
        'form_type' => 'scope_review',
        'data' => [
            'full_name' => 'Muted User',
            'email' => 'muted@example.com',
            'venture_name' => 'Growth Labs',
            'venture_summary' => 'A growing venture.',
            'scope_questions' => 'How do we improve distribution?',
        ],
    ];

    $this->postJson('/api/v1/form-submission', $payload)
        ->assertCreated();

    Mail::assertNothingSent();
});

