<?php

declare(strict_types=1);

namespace Modules\Members\Enums;

/**
 * The result of one attempt to prove membership (ADR-030). A person has at most
 * one open (review) attempt; sending new details withdraws it.
 */
enum VerificationResult: string
{
    case Approved = 'approved';
    case Review = 'review';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
