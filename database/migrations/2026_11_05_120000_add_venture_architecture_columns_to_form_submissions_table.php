<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add the Venture Architecture columns and processing states.
     *
     * The migration is intentionally idempotent: it may re-run against a table
     * that already has some (or all) of the columns, for example when restoring
     * a legacy schema in tests. Existing rows and the JSON `data` payload are
     * never altered.
     */
    public function up(): void
    {
        $columns = [
            'undertaking_name',
            'architecture_entry_path',
            'architecture_request_type',
            'expected_architecture_outcome',
            'authority_to_submit',
            'authority_to_submit_at',
            'known_constraints_requirements',
            'supporting_documents_links',
            'diagnostic_reference',
            'case_reference',
            'submission_reference',
            'request_status',
            'engagement_authorization',
            'diagnostic_authorization',
            'processing_delivery_status',
        ];

        $missing = array_values(array_filter(
            $columns,
            fn (string $column) => ! Schema::hasColumn('form_submissions', $column),
        ));

        if ($missing === []) {
            return;
        }

        Schema::table('form_submissions', function (Blueprint $table) use ($missing) {
            if (in_array('undertaking_name', $missing, true)) {
                $table->string('undertaking_name')->nullable();
            }

            if (in_array('architecture_entry_path', $missing, true)) {
                $table->string('architecture_entry_path')->nullable();
            }

            if (in_array('architecture_request_type', $missing, true)) {
                $table->string('architecture_request_type')->nullable();
            }

            if (in_array('expected_architecture_outcome', $missing, true)) {
                $table->text('expected_architecture_outcome')->nullable();
            }

            if (in_array('authority_to_submit', $missing, true)) {
                $table->boolean('authority_to_submit')->nullable();
            }

            if (in_array('authority_to_submit_at', $missing, true)) {
                $table->timestamp('authority_to_submit_at')->nullable();
            }

            if (in_array('known_constraints_requirements', $missing, true)) {
                $table->text('known_constraints_requirements')->nullable();
            }

            if (in_array('supporting_documents_links', $missing, true)) {
                $table->json('supporting_documents_links')->nullable();
            }

            if (in_array('diagnostic_reference', $missing, true)) {
                $table->string('diagnostic_reference')->nullable();
            }

            if (in_array('case_reference', $missing, true)) {
                $table->string('case_reference')->nullable();
            }

            if (in_array('submission_reference', $missing, true)) {
                $table->string('submission_reference')->nullable();
            }

            if (in_array('request_status', $missing, true)) {
                $table->string('request_status')->nullable();
            }

            if (in_array('engagement_authorization', $missing, true)) {
                $table->string('engagement_authorization')->nullable();
            }

            if (in_array('diagnostic_authorization', $missing, true)) {
                $table->string('diagnostic_authorization')->nullable();
            }

            if (in_array('processing_delivery_status', $missing, true)) {
                $table->string('processing_delivery_status')->nullable();
            }
        });
    }

    public function down(): void
    {
        $columns = [
            'undertaking_name',
            'architecture_entry_path',
            'architecture_request_type',
            'expected_architecture_outcome',
            'authority_to_submit',
            'authority_to_submit_at',
            'known_constraints_requirements',
            'supporting_documents_links',
            'diagnostic_reference',
            'submission_reference',
            'request_status',
            'engagement_authorization',
            'diagnostic_authorization',
            'processing_delivery_status',
        ];

        $present = array_values(array_filter(
            $columns,
            fn (string $column) => Schema::hasColumn('form_submissions', $column),
        ));

        if ($present === []) {
            return;
        }

        Schema::table('form_submissions', function (Blueprint $table) use ($present) {
            $table->dropColumn($present);
        });
    }
};
