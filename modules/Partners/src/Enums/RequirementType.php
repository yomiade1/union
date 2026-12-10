<?php

declare(strict_types=1);

namespace Modules\Partners\Enums;

/**
 * What kind of task a requirement is (S4.08, ADR-039). Each type has its own
 * rules shape (RequirementRules) and, from S4.10, a task handler.
 */
enum RequirementType: string
{
    case Field = 'field';
    case Question = 'question';
    case Training = 'training';
    case Document = 'document';
    case Check = 'check';
    case BankAccount = 'bank_account';
    case Brand = 'brand';
    case Locations = 'locations';
    case Agreement = 'agreement';
    /** "Invite staff" (S5.08): passed while another person is active on the team. */
    case Team = 'team';
    /** "Your first deal" (S5.12): passed when enough deals are sent; Offers registers its handler. */
    case Offer = 'offer';

    public function label(): string
    {
        return (string) __('partners.requirements.types.'.$this->value);
    }
}
