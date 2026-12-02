<?php

namespace App\Services;

use App\Models\CareerApplication;
use App\Models\FormSubmission;
use App\Models\VentureDiagnostic;

class SubmissionCopyExporter
{
    private const TIMELINE_OPTIONS = [
        'immediate' => 'Immediate (within 2 weeks)',
        'short' => 'Short-term (1–3 months)',
        'medium' => 'Medium-term (3–6 months)',
        'long' => 'Long-term (6+ months)',
        'flexible' => 'Flexible',
    ];

    private const ARCHITECTURE_ENTRY_OPTIONS = [
        'STANDALONE' => 'Standalone Architecture',
        'DIAGNOSTIC_LED' => 'Following NezVIP Diagnostic',
        'UNDETERMINED' => 'Not Sure',
    ];

    private const ARCHITECTURE_REQUEST_OPTIONS = [
        'FULL_MASTER' => 'Full / Master Architecture',
        'SPECIFIC_SPECIALIST' => 'Specific / Specialist Architecture',
        'RE_ARCHITECTURE' => 'Re-Architecture',
        'NEW_PROJECT' => 'New Project',
        'UNDETERMINED_SCOPE' => 'Not Sure Yet',
    ];

    public function forFormSubmission(FormSubmission $submission, array $related = [], array $contradictions = []): string
    {
        $data = $submission->data ?? [];
        $schema = $this->formSchema($submission->form_type);

        if ($schema === null) {
            return $this->genericFormSubmission($submission, $related, $contradictions);
        }

        $lines = $this->header(
            service: $schema['service'],
            reference: $submission->submission_reference ?: $submission->reference,
            caseReference: $submission->case_reference,
            submittedAt: $submission->created_at,
            status: $submission->status,
            extra: $this->architectureHeader($submission, $data),
        );

        foreach ($schema['sections'] as $section) {
            $lines[] = '';
            $lines[] = $section['title'];

            foreach ($section['fields'] as $field) {
                $value = $this->valueFor($data, $field);

                if (($field['key'] ?? null) === 'target_market' && isset($data['target_market_label'])) {
                    $value = $this->value($data['target_market_label']);
                }

                $lines[] = $this->line($field['label'], $value);
            }
        }

        $lines[] = '';
        $lines[] = $this->line('Related Case / Prior Submission References', $this->relatedReferences($related));
        $lines[] = $this->line('Clarification / Correction References', $this->correctionReferences($contradictions));

        return implode("\n", $lines);
    }

    public function forDiagnostic(VentureDiagnostic $diagnostic, array $related = [], array $contradictions = []): string
    {
        $lines = $this->header(
            service: 'Venture Diagnostic',
            reference: $diagnostic->reference,
            caseReference: $diagnostic->case_reference,
            submittedAt: $diagnostic->created_at,
            status: $diagnostic->status,
        );

        foreach ($this->diagnosticSections() as $section) {
            $lines[] = '';
            $lines[] = $section['title'];

            foreach ($section['fields'] as $field) {
                $lines[] = $this->line($field['label'], $this->valueFor($diagnostic->toArray(), $field));
            }
        }

        $lines[] = '';
        $lines[] = $this->line('Related Case / Prior Submission References', $this->relatedReferences($related));
        $lines[] = $this->line('Clarification / Correction References', $this->correctionReferences($contradictions));

        return implode("\n", $lines);
    }

    public function forCareerApplication(CareerApplication $application): string
    {
        $lines = $this->header(
            service: 'Career Application',
            reference: 'CA-'.str_pad((string) $application->id, 6, '0', STR_PAD_LEFT),
            caseReference: null,
            submittedAt: $application->created_at,
            status: $application->status,
        );

        $fields = [
            ['key' => 'full_name', 'label' => 'Full Name'],
            ['key' => 'email', 'label' => 'Email'],
            ['key' => 'location', 'label' => 'Location'],
            ['key' => 'role_applied_for', 'label' => 'Role Applied For'],
            ['key' => 'relevant_experience', 'label' => 'Relevant Experience'],
            ['key' => 'profile_link', 'label' => 'Profile Link'],
            ['key' => 'admin_notes', 'label' => 'Admin Notes'],
        ];

        $lines[] = '';
        $lines[] = 'Application';

        foreach ($fields as $field) {
            $lines[] = $this->line($field['label'], $this->value($application->getAttribute($field['key'])));
        }

        if ($application->relationLoaded('career') && $application->career) {
            $lines[] = $this->line('Venture', $this->value($application->career->venture_name));
            $lines[] = $this->line('Career Role', $this->value($application->career->role_title));
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    private function architectureHeader(FormSubmission $submission, array $data): array
    {
        if ($submission->form_type !== 'venture_architecture_request') {
            return [];
        }

        $authority = $submission->authority_to_submit;
        $authorityAt = $submission->authority_to_submit_at;

        if ($authority === true) {
            $authorityText = 'Yes'.($authorityAt ? ' ('.$this->dateTime($authorityAt).')' : '');
        } elseif ($authority === false) {
            $authorityText = 'No';
        } else {
            $authorityText = 'NOT PROVIDED';
        }

        $diagnosticAuthorization = $submission->diagnostic_authorization
            ?: ($data['diagnostic_authorization'] ?? null);
        $diagnosticReference = $submission->diagnostic_reference ?: ($data['diagnostic_reference'] ?? null);

        $diagnosticText = match (true) {
            $diagnosticAuthorization === 'NOT_APPLICABLE' => 'NOT APPLICABLE',
            $diagnosticAuthorization === 'VERIFIED' && $diagnosticReference => 'VERIFIED (ref: '.$diagnosticReference.')',
            default => $this->value($diagnosticAuthorization, 'NOT APPLICABLE'),
        };

        return [
            $this->line('Request Status', $this->value($submission->request_status ?? ($data['request_status'] ?? null), 'UNKNOWN')),
            $this->line('Engagement Authorization', $this->status($submission->engagement_authorization ?? ($data['engagement_authorization'] ?? null), 'NOT VERIFIED')),
            $this->line('Diagnostic Architecture Authorization', $diagnosticText),
            $this->line('Document / Delivery Status', $this->value($submission->processing_delivery_status ?? ($data['processing_delivery_status'] ?? null), 'NONE')),
            $this->line('Authority to Submit Declaration', $authorityText),
        ];
    }

    /**
     * @return array<int, string>
     */
    private function header(
        string $service,
        ?string $reference,
        ?string $caseReference,
        mixed $submittedAt,
        ?string $status,
        array $extra = [],
    ): array {
        $lines = [
            'SUBMISSION DATA — '.strtoupper($service),
            str_repeat('=', 60),
            $this->line('Submission Reference', $this->value($reference, 'NOT PROVIDED')),
            $this->line('Case Reference', $this->value($caseReference, 'NOT PROVIDED')),
            $this->line('Submitted At', $submittedAt ? $this->dateTime($submittedAt) : 'NOT PROVIDED'),
            $this->line('Service', $service),
            $this->line('Record Status', $this->value($status, 'UNKNOWN')),
        ];

        return array_merge($lines, $extra);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{service: string, sections: array<int, array{title: string, fields: array<int, array<string, mixed>>}>}|null
     */
    private function formSchema(string $formType): ?array
    {
        $schema = match ($formType) {
            'scope_review' => [
                'service' => 'Scope Review',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('venture_name', 'Venture Name'),
                        $this->field('venture_summary', 'Where the undertaking currently stands'),
                        $this->field('scope_questions', 'Immediate issue / objective and missing information'),
                    ]),
                ],
            ],
            'venture_orientation' => [
                'service' => 'Strategic Venture Orientation',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('venture_name', 'Venture Name'),
                        $this->field('venture_summary', 'Where the undertaking currently stands'),
                        $this->field('scope_questions', 'Immediate issue / objective and missing information'),
                    ]),
                ],
            ],
            'venture_deconstruction' => [
                'service' => 'Venture Deconstruction',
                'sections' => [
                    $this->section('Venture', [
                        $this->field('venture_description', 'What are you building, operating or considering?'),
                        $this->field('value_claim', 'What do you believe the customer receives or pays for?'),
                        $this->field('current_uncertainty', 'What decision, challenge or uncertainty are you facing right now?'),
                        $this->field('target_market', 'Where is the undertaking mainly intended to operate or sell?'),
                        $this->field('additional_context', 'Anything else that may matter?'),
                        $this->field('operating_facts', 'Operating Facts'),
                    ]),
                    $this->section('Contact', [
                        $this->field('full_name', 'Your name'),
                        $this->field('email', 'Where should we send your result?'),
                    ]),
                ],
            ],
            'venture_synthesis' => [
                'service' => 'Venture Synthesis',
                'sections' => [
                    $this->section('Venture Basics', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('venture_name', 'Venture Name'),
                        $this->field('category', 'Category / industry'),
                        $this->field('target_market', 'Country / primary market of operation'),
                        $this->field('venture_description', 'Factual description of the venture'),
                    ]),
                    $this->section('Offering & Model', [
                        $this->field('offering', 'What is the venture offering / selling?'),
                        $this->field('economic_actor', 'Who is the customer / economic actor that pays?'),
                        $this->field('value_claim', 'What value does that actor receive?'),
                        $this->field('revenue_model', 'How does revenue currently work?'),
                        $this->field('pricing_logic', 'Pricing / payment logic'),
                        $this->field('delivery_process', 'How is the offering delivered end to end?'),
                        $this->field('roles_dependencies', 'Who performs the work, and what are the key dependencies?'),
                    ]),
                    $this->section('Control, Growth & Demand', [
                        $this->field('control_points', 'What does the venture control — assets, IP, licenses, access?'),
                        $this->field('growth_mechanism', 'How would growth happen structurally — what repeats or compounds?'),
                        $this->field('founder_dependence', 'How dependent is the venture on the founder or a few key people?'),
                        $this->field('demand_origin', 'Where does demand originate, and who is responsible for generating it?'),
                        $this->field('constraints', 'Regulatory, capital or operating constraints to note'),
                    ]),
                    $this->section('Evidence & Confirmation', [
                        $this->field('proof_links', 'Links to evidence — deck, site, docs, metrics'),
                        $this->field('unresolved_items', 'Contradictions or items not yet confirmed'),
                        $this->field('confirm_factual', 'I confirm this is a fair factual representation of the venture as far as I know.'),
                    ]),
                ],
            ],
            'institutional_brief' => [
                'service' => 'Institutional Brief',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('institution_name', 'Institution Name'),
                        $this->field('institution_type', 'Institution Type', $this->institutionTypeOptions()),
                        $this->field('country', 'Country / Geography'),
                        $this->field('objective', 'Objective / Mandate'),
                        $this->field('desired_outcomes', 'Desired Outcomes'),
                        $this->field('timeline', 'Timeline', self::TIMELINE_OPTIONS),
                        $this->field('budget_range', 'Budget Range', $this->institutionalBudgetOptions()),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'licensing_review' => [
                'service' => 'Licensing Review',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('organization_name', 'Organization Name'),
                        $this->field('deployment_scope', 'Deployment Scope', [
                            'single-site' => 'Single-site',
                            'multi-site' => 'Multi-site',
                            'national' => 'National',
                            'joint-venture' => 'Joint Venture',
                        ]),
                        $this->field('sector', 'Sector'),
                        $this->field('geography', 'Geography'),
                        $this->field('timeline', 'Timeline', self::TIMELINE_OPTIONS),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'investor_brief' => [
                'service' => 'Investor Brief',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('investor_type', 'Investor Type', $this->investorTypeOptions()),
                        $this->field('ticket_size_range', 'Ticket Size Range', $this->ticketSizeOptions()),
                        $this->field('geography', 'Geography'),
                        $this->field('investment_thesis', 'Investment Thesis'),
                        $this->field('timeline', 'Timeline', self::TIMELINE_OPTIONS),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'production_partner' => [
                'service' => 'Production Partner',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('company_name', 'Company Name'),
                        $this->field('location', 'Location'),
                        $this->field('capability_description', 'Capability Description'),
                        $this->field('capacity_volume', 'Capacity / Volume'),
                        $this->field('certifications', 'Certifications'),
                        $this->field('reference_links', 'Reference Links'),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'distribution_partner' => [
                'service' => 'Distribution Partner',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('company_name', 'Company Name'),
                        $this->field('territory', 'Territory / Coverage'),
                        $this->field('channels', 'Channels'),
                        $this->field('logistics_capability', 'Logistics Capability'),
                        $this->field('references', 'References'),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'insights_subscribe' => [
                'service' => 'Insights Subscription',
                'sections' => [
                    $this->section('Subscription', [
                        $this->field('email', 'Email'),
                        $this->field('interest_tags', 'Interest Tags', $this->interestTagOptions()),
                    ]),
                ],
            ],
            'insights_request_report' => [
                'service' => 'Insight Report Request',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('organization_name', 'Organization'),
                        $this->field('report_title', 'Report Category / Specific Report'),
                    ]),
                ],
            ],
            'media_inquiry' => [
                'service' => 'Media Inquiry',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('media_outlet', 'Media Outlet / Organization'),
                        $this->field('inquiry_type', 'Inquiry Type', $this->mediaTypeOptions()),
                        $this->field('subject', 'Subject'),
                        $this->field('deadline', 'Deadline (if applicable)'),
                        $this->field('message', 'Message'),
                    ]),
                ],
            ],
            'career_application' => [
                'service' => 'Career Application',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('location', 'Location'),
                        $this->field('role_applied_for', 'Role Applied For'),
                        $this->field('relevant_experience', 'Relevant Experience'),
                        $this->field('profile_link', 'Profile Link'),
                        $this->field('venture_interest', 'Venture Interest'),
                        $this->field('notes', 'Additional Notes'),
                    ]),
                ],
            ],
            'program_brief_request' => [
                'service' => 'Program Brief Request',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('organization', 'Organization'),
                        $this->field('program_interest', 'Program of Interest', $this->programOptions()),
                        $this->field('venture_context', 'Venture Context'),
                        $this->field('objectives', 'Objectives'),
                        $this->field('timeline', 'Timeline', self::TIMELINE_OPTIONS),
                        $this->field('diagnostic_status', 'Diagnostic Status'),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'retainer_request' => [
                'service' => 'Retainer Request',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('organization', 'Organization'),
                        $this->field('retainer_type', 'Retainer Type', $this->retainerTypeOptions()),
                        $this->field('venture_context', 'Venture / Institutional Context'),
                        $this->field('scope_description', 'Scope Description'),
                        $this->field('duration', 'Preferred Duration', $this->durationOptions()),
                        $this->field('diagnostic_reference', 'Diagnostic Reference (if applicable)'),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            'venture_architecture_request' => [
                'service' => 'Venture Architecture Request',
                'sections' => [
                    $this->section('Submission', [
                        $this->field('full_name', 'Full Name'),
                        $this->field('email', 'Email'),
                        $this->field('organization', 'Organization'),
                        $this->field('undertaking_name', 'Undertaking / Venture / Project Name'),
                        $this->field('architecture_entry_path', 'Architecture Entry Path', self::ARCHITECTURE_ENTRY_OPTIONS),
                        $this->field('architecture_request_type', 'Architecture Request Type', self::ARCHITECTURE_REQUEST_OPTIONS),
                        $this->field('undertaking_context', 'Undertaking Context'),
                        $this->field('scope_description', 'Requested Design Work / Scope'),
                        $this->field('expected_architecture_outcome', 'Expected Architecture Outcome'),
                        $this->field('known_constraints_requirements', 'Known Constraints / Requirements'),
                        $this->field('supporting_documents_links', 'Supporting Documents / Links'),
                        $this->field('diagnostic_reference', 'Diagnostic Reference'),
                        $this->field('notes', 'Notes'),
                    ]),
                ],
            ],
            default => null,
        };

        return $schema;
    }

    /**
     * @return array<int, array{title: string, fields: array<int, array<string, mixed>>}>
     */
    private function diagnosticSections(): array
    {
        return [
            $this->section('Identity / Intake Type', [
                $this->field('intake_type', 'Intake Type', [
                    'new-venture' => 'New Venture Diagnostic',
                    'existing-reeval' => 'Existing Venture Re-Evaluation (Structural Change)',
                    'nezcva-override' => 'NezCVA Override Re-Evaluation',
                    'internal-nez' => 'Internal Nez Venture',
                ]),
                $this->field('full_name', 'Full Name'),
                $this->field('email', 'Email'),
                $this->field('location', 'Location'),
                $this->field('organization_name', 'Organization Name'),
                $this->field('organization_type', 'Organization Type', $this->organizationTypeOptions()),
                $this->field('role_title', 'Role / Title'),
            ]),
            $this->section('Venture Identity (UVCP)', [
                $this->field('venture_name', 'Venture Name'),
                $this->field('industry_category', 'Industry / Category'),
                $this->field('venture_description', 'One-Paragraph Factual Venture Description'),
            ]),
            $this->section('Offering & Value (UVCP)', [
                $this->field('what_is_sold', 'What is being sold?'),
                $this->field('primary_customer_type', 'Primary Customer Type'),
                $this->field('core_value_proposition', 'Core Value Proposition (functional, not marketing)'),
            ]),
            $this->section('Business Model Architecture', [
                $this->field('revenue_model', 'Revenue Model'),
                $this->field('pricing_logic', 'Pricing Logic (structural, not tactical pricing)'),
                $this->field('payment_flow', 'Payment Flow / Settlement Structure'),
                $this->field('revenue_risk_carrier', 'Who carries revenue risk if demand fluctuates?'),
            ]),
            $this->section('Operational Infrastructure', [
                $this->field('delivery_process', 'How is the offering delivered end-to-end?'),
                $this->field('who_performs_work', 'Who performs the work? (founder, staff, partners, contractors)'),
                $this->field('operational_dependencies', 'Key Operational Dependencies (suppliers, platforms, logistics, tools, partners)'),
                $this->field('scale_bottleneck', 'What breaks first if volume doubles?'),
            ]),
            $this->section('Control & Advantage', [
                $this->field('claimed_bottlenecks', 'Claimed Bottlenecks / Control Points'),
                $this->field('assets_ip_licenses', 'Assets / IP / Licenses / Exclusive Access'),
                $this->field('competitive_positioning', 'Competitive Positioning Claims (descriptive, not persuasive)'),
            ]),
            $this->section('Growth & Scale', [
                $this->field('growth_mechanism', 'Expected Growth Mechanism (structural, not aspirational)'),
                $this->field('founder_role', 'Role of Founder / Key Operators'),
                $this->field('replaceability_assumptions', 'Replaceability Assumptions Over Time'),
            ]),
            $this->section('Demand Context', [
                $this->field('customer_awareness', 'How do customers become aware of the offering?'),
                $this->field('demand_origin', 'Where does demand structurally originate?'),
                $this->field('demand_responsibility', 'Who is responsible for generating demand?'),
                $this->field('demand_ownership', 'Is demand owned centrally or delegated locally?'),
                $this->field('underperformance_impact', 'What happens to demand if sellers/partners/operators underperform?'),
                $this->field('new_seller_benefits', 'Do new sellers/partners benefit from pre-existing demand?'),
                $this->field('demand_dynamics', 'Does demand compound, persist, or decay as the venture grows?'),
            ]),
            $this->section('Risk & Constraints', [
                $this->field('capital_intensity', 'Capital Intensity Characteristics'),
                $this->field('regulatory_constraints', 'Regulatory / Legal Constraints'),
                $this->field('known_risks', 'Known Fragilities / Systemic Risks'),
            ]),
            $this->section('Notes & Clarifications', [
                $this->field('additional_context', 'Additional Factual Context'),
                $this->field('known_unknowns', 'Known Unknowns'),
                $this->field('declared_exclusions', 'Declared Exclusions / Non-Goals'),
            ]),
            $this->section('Budget, Timeline & Consent', [
                $this->field('budget_range', 'Budget Range', [
                    '1500-3000' => 'USD 1,500 – 3,000 (Bounded Venture Diagnostic)',
                    '5000-10000' => 'USD 5,000 – 10,000 (Complex / Operating Venture Diagnostic)',
                    '15000-35000' => 'USD 15,000 – 35,000 (Institutional / System Diagnostic)',
                ]),
                $this->field('timeline', 'Delivery', [
                    'standard' => 'Delivery schedule is confirmed after intake and scope review.',
                ]),
                $this->field('proof_links', 'Proof Links'),
                $this->field('consent_packet_only', 'I understand Nez systems operate only on the submitted packet. Information not included cannot be considered in the diagnostic.'),
                $this->field('consent_no_trade_secrets', 'I will not submit confidential trade secrets unless necessary for accurate diagnosis.'),
                $this->field('consent_diagnosis_outcomes', 'I understand diagnostic outcomes may include: Proceed, Proceed with Constraints, Re-Architecture Required, or Non-Advancement.'),
                $this->field('sensitive_info_warning', 'I acknowledge that sensitive information submitted is at my own discretion and risk.'),
                $this->field('admin_notes', 'Admin Notes'),
                $this->field('recommended_action', 'Recommended Action'),
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function genericFormSubmission(FormSubmission $submission, array $related, array $contradictions): string
    {
        $lines = $this->header(
            service: FormSubmission::labelFor($submission->form_type),
            reference: $submission->submission_reference ?: $submission->reference,
            caseReference: $submission->case_reference,
            submittedAt: $submission->created_at,
            status: $submission->status,
        );

        $lines[] = '';
        $lines[] = 'Submission';

        foreach (($submission->data ?? []) as $key => $value) {
            if (in_array($key, [
                'request_status',
                'engagement_authorization',
                'diagnostic_authorization',
                'processing_delivery_status',
                'case_linkage_status',
                'case_reference',
                'submission_reference',
            ], true)) {
                continue;
            }

            $lines[] = $this->line($this->humanize($key), $this->value($value));
        }

        $lines[] = '';
        $lines[] = $this->line('Related Case / Prior Submission References', $this->relatedReferences($related));
        $lines[] = $this->line('Clarification / Correction References', $this->correctionReferences($contradictions));

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>  $field
     */
    private function valueFor(array $data, array $field): string
    {
        $key = (string) ($field['key'] ?? '');
        $value = $data[$key] ?? null;
        $options = $field['options'] ?? null;

        if (is_array($value)) {
            if ($options && array_is_list($value)) {
                $value = array_map(fn ($item) => $options[$item] ?? $item, $value);
            }

            return $this->value($value);
        }

        if ($options && $value !== null && $value !== '') {
            return (string) ($options[$value] ?? $value);
        }

        return $this->value($value);
    }

    private function value(mixed $value, string $missing = 'NOT PROVIDED'): string
    {
        if ($value === null) {
            return $missing;
        }

        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            if ($value === []) {
                return $missing;
            }

            $values = array_map(function ($item) {
                if (is_array($item)) {
                    return implode(', ', array_map(fn ($nested) => $this->value($nested), $item));
                }

                return (string) $item;
            }, $value);

            return implode(', ', $values);
        }

        if (is_string($value) && trim($value) === '') {
            return $missing;
        }

        return (string) $value;
    }

    private function status(?string $value, string $fallback): string
    {
        if ($value === null || $value === '') {
            return $fallback;
        }

        return str_replace('_', ' ', $value);
    }

    private function line(string $label, string $value): string
    {
        return $label.': '.$value;
    }

    private function dateTime(mixed $value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('j F Y, H:i T');
        }

        return (string) $value;
    }

    private function relatedReferences(array $related): string
    {
        $references = array_values(array_filter(array_map(
            fn ($record) => is_array($record) ? ($record['reference'] ?? null) : null,
            $related,
        )));

        return $references === [] ? 'NONE' : implode(', ', $references);
    }

    private function correctionReferences(array $contradictions): string
    {
        $references = [];

        foreach ($contradictions as $contradiction) {
            if (! is_array($contradiction)) {
                continue;
            }

            if (! empty($contradiction['previous_reference'])) {
                $references[] = $contradiction['previous_reference'];
            }

            if (! empty($contradiction['current_reference'])) {
                $references[] = $contradiction['current_reference'];
            }
        }

        $references = array_values(array_unique($references));

        return $references === [] ? 'NONE' : implode(', ', $references);
    }

    private function humanize(string $key): string
    {
        return str($key)->replace('_', ' ')->title()->toString();
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array{title: string, fields: array<int, array<string, mixed>>}
     */
    private function section(string $title, array $fields): array
    {
        return ['title' => $title, 'fields' => $fields];
    }

    /**
     * @param  array<string, string>|null  $options
     * @return array<string, mixed>
     */
    private function field(string $key, string $label, ?array $options = null): array
    {
        $field = ['key' => $key, 'label' => $label];

        if ($options !== null) {
            $field['options'] = $options;
        }

        return $field;
    }

    /**
     * @return array<string, string>
     */
    private function institutionTypeOptions(): array
    {
        return [
            'government' => 'Government',
            'bank' => 'Bank / Financial Institution',
            'development-agency' => 'Development Agency',
            'corporate' => 'Corporate',
            'ngo' => 'NGO',
            'investment-fund' => 'Investment Fund',
            'multilateral' => 'Multilateral Organization',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function institutionalBudgetOptions(): array
    {
        return [
            '25000-50000' => 'USD 25,000 – 50,000',
            '50000-100000' => 'USD 50,000 – 100,000',
            '100000-250000' => 'USD 100,000 – 250,000',
            '250000-500000' => 'USD 250,000 – 500,000',
            '500000+' => 'USD 500,000+',
            'tbd' => 'To be discussed',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function investorTypeOptions(): array
    {
        return [
            'angel' => 'Angel Investor',
            'vc' => 'Venture Capital',
            'pe' => 'Private Equity',
            'family-office' => 'Family Office',
            'dfi' => 'Development Finance Institution',
            'corporate-vc' => 'Corporate VC',
            'fund-of-funds' => 'Fund of Funds',
            'hnwi' => 'High Net Worth Individual',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function ticketSizeOptions(): array
    {
        return [
            '50k-250k' => 'USD 50,000 – 250,000',
            '250k-500k' => 'USD 250,000 – 500,000',
            '500k-1m' => 'USD 500,000 – 1,000,000',
            '1m-5m' => 'USD 1,000,000 – 5,000,000',
            '5m+' => 'USD 5,000,000+',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function interestTagOptions(): array
    {
        return [
            'venture-intelligence' => 'Venture Intelligence',
            'market-analysis' => 'Market Analysis',
            'execution-playbooks' => 'Execution Playbooks',
            'failure-diagnostics' => 'Failure Diagnostics',
            'category-blueprints' => 'Category Blueprints',
            'institutional-programs' => 'Institutional Programs',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function mediaTypeOptions(): array
    {
        return [
            'press' => 'Press Coverage',
            'interview' => 'Interview Request',
            'speaking' => 'Speaking Engagement',
            'partnership' => 'Media Partnership',
            'other' => 'Other',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function programOptions(): array
    {
        return [
            'nezda' => 'NezDA — Nez Demand Architecture',
            'market-entry' => 'Market Entry Systems',
            'design-sprint' => 'Venture Design Sprint (30 Days)',
            'build-program' => 'Venture Build Program (90 Days)',
            'acceleration' => 'Venture Acceleration Program (6–12 Months)',
            'architecture-redesign' => 'Execution Architecture Redesign',
            'institutional-architecture' => 'Institutional Program Architecture',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function retainerTypeOptions(): array
    {
        return [
            'venture-engineering' => 'Venture Engineering Oversight',
            'execution-advisory' => 'Execution Advisory',
            'institutional-program' => 'Institutional Program Support',
            'scale-architecture' => 'Scale Architecture Review',
            'governance-review' => 'Governance Review',
            'custom' => 'Custom Engagement',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function durationOptions(): array
    {
        return [
            '3-months' => '3 Months',
            '6-months' => '6 Months',
            '12-months' => '12 Months',
            'ongoing' => 'Ongoing',
            'tbd' => 'To be discussed',
        ];
    }

    /**
     * @return array<string, string>
     */
    private function organizationTypeOptions(): array
    {
        return [
            'startup' => 'Startup',
            'sme' => 'SME',
            'corporate' => 'Corporate',
            'government' => 'Government',
            'ngo' => 'NGO',
            'agency' => 'Development Agency',
            'fund' => 'Investment Fund',
            'other' => 'Other',
        ];
    }
}
