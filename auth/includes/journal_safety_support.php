<?php
declare(strict_types=1);

const JOURNAL_AI_APPROVED_DISCLAIMER = 'AI-generated analysis may be inaccurate and should be reviewed in context. It is intended for supportive self-reflection and is not a medical diagnosis or clinical assessment.';

function journalAiDisclaimerText(): string
{
    return JOURNAL_AI_APPROVED_DISCLAIMER;
}

function journalAiGeneralSupportMessage(): string
{
    return 'If this reflection brings up difficult feelings, consider speaking with someone you trust, an adviser, a counselor, or another qualified support person.';
}

function journalAiReflectionIsDisplayable(array $journal): bool
{
    return ($journal['entry_type'] ?? null) === 'text'
        && ($journal['ai_analysis_status'] ?? null) === 'complete'
        && in_array(
            $journal['ai_emotion'] ?? null,
            ['Happy', 'Sad', 'Anxious', 'Angry', 'Calm', 'Neutral'],
            true
        )
        && is_string($journal['ai_summary'] ?? null)
        && trim($journal['ai_summary']) !== ''
        && is_string($journal['ai_reflection'] ?? null)
        && trim($journal['ai_reflection']) !== '';
}

/**
 * These contact details MUST be re-verified against authoritative Philippine
 * sources immediately before production deployment.
 */
function journalSafetyPhilippineSupportResources(): array
{
    return [
        [
            'display_name' => 'National Center for Mental Health (NCMH)',
            'purpose' => 'Mental-health crisis support',
            'contacts' => [
                ['label' => 'Crisis hotline', 'value' => '1553'],
                ['label' => 'Mobile', 'value' => '0917-899-8727'],
            ],
            'availability' => null,
            'geographic_scope' => 'Philippines',
            'verification_date' => '2026-10-07',
            'source_reference' => [
                'authority' => 'National Center for Mental Health',
                'reference' => 'Official NCMH or Department of Health publication',
            ],
        ],
        [
            'display_name' => 'Unified 911',
            'purpose' => 'Immediate danger or emergency',
            'contacts' => [
                ['label' => 'Emergency', 'value' => '911'],
            ],
            'availability' => null,
            'geographic_scope' => 'Philippines',
            'verification_date' => '2026-10-07',
            'source_reference' => [
                'authority' => 'Philippine government emergency services',
                'reference' => 'Official Unified 911 publication',
            ],
        ],
    ];
}

function journalSafetySupportPresentation(string $classification): ?array
{
    if ($classification === 'potential_distress') {
        return [
            'heading' => 'You don’t have to carry this alone',
            'message' => 'If things feel difficult right now, consider reaching out to someone you trust, such as a friend, family member, adviser, or counselor. Asking for support can be a helpful next step.',
            'show_resources' => false,
            'resources' => [],
        ];
    }

    if ($classification === 'potential_self_harm') {
        return [
            'heading' => 'Please connect with support now',
            'message' => 'You deserve support right now. Please contact someone you trust or a qualified counselor and stay connected with them if you can. If you may be in immediate danger, contact emergency services or one of the support services below.',
            'show_resources' => true,
            'resources' => journalSafetyPhilippineSupportResources(),
        ];
    }

    return null;
}
