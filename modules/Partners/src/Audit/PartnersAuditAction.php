<?php

declare(strict_types=1);

namespace Modules\Partners\Audit;

use Modules\Core\Audit\AuditAction;

/**
 * Audit action names for the Partners module, `partners.<subject>.<verb>`.
 * Constants are added by the slices that write them. Before, after and meta
 * keys must avoid every substring Mask::SENSITIVE_KEY masks (M4 plan,
 * cross-cutting rules); the tax number is only ever `tax_number_set`.
 */
interface PartnersAuditAction extends AuditAction
{
    public const string PARTNER_USER_ADDED = 'partners.partner_user.added';

    public const string PARTNER_APPLIED = 'partners.partner.applied';

    public const string PARTNER_PHONE_CONFIRMED = 'partners.partner.phone_confirmed';

    public const string PARTNER_USER_INVITED = 'partners.partner_user.invited';

    public const string ACCESS_REQUEST_APPROVED = 'partners.access_request.approved';

    public const string ACCESS_REQUEST_DECLINED = 'partners.access_request.declined';

    public const string REQUIREMENT_SET_SAVED = 'partners.requirement_set.saved';

    public const string REQUIREMENT_SAVED = 'partners.requirement.saved';

    public const string REQUIREMENT_RETIRED = 'partners.requirement.retired';

    public const string REQUIREMENT_STATUS_CHANGED = 'partners.requirement.status_changed';

    public const string REQUIREMENT_EARLY_REVIEW = 'partners.requirement.early_review';

    public const string PARTNER_SUBMITTED = 'partners.partner.submitted';

    public const string PARTNER_UPDATED = 'partners.partner.updated';

    public const string REQUIREMENT_ANSWERED = 'partners.requirement.answered';

    public const string REQUIREMENT_ACKNOWLEDGED = 'partners.requirement.acknowledged';

    public const string DOCUMENT_UPLOADED = 'partners.document.uploaded';

    public const string DOCUMENT_DOWNLOADED = 'partners.document.downloaded';

    public const string CHECK_RUN = 'partners.check.run';

    public const string CAC_CONFIRMED = 'partners.cac.confirmed';

    public const string BANK_ACCOUNT_SAVED = 'partners.bank_account.saved';

    public const string BANK_LETTER_UPLOADED = 'partners.bank_account.letter_uploaded';

    public const string BRAND_SAVED = 'partners.brand.saved';

    public const string BRAND_LOGO_CHANGED = 'partners.brand.logo_changed';

    public const string BRAND_MADE_PRIMARY = 'partners.brand.made_primary';

    public const string BRAND_DELETED = 'partners.brand.deleted';

    public const string LOCATION_SAVED = 'partners.location.saved';

    public const string LOCATION_CLOSED = 'partners.location.closed';

    public const string LOCATION_HOLIDAY_SAVED = 'partners.location.holiday_saved';

    public const string LOCATION_IMPORT_SAVED = 'partners.location_import.saved';

    public const string LOCATIONS_EXPORTED = 'partners.locations.exported';

    public const string AGREEMENT_SAVED = 'partners.agreement.saved';

    public const string AGREEMENT_PUBLISHED = 'partners.agreement.published';

    public const string AGREEMENT_SIGNED = 'partners.agreement.signed';

    public const string AGREEMENT_DOWNLOADED = 'partners.agreement.downloaded';

    public const string PARTNER_CREATED_ON_BEHALF = 'partners.partner.created_on_behalf';

    public const string PARTNER_INVITED_TO_FINISH = 'partners.partner.invited_to_finish';

    public const string PARTNER_HANDED_OVER = 'partners.partner.handed_over';

    public const string REQUIREMENT_WAIVED = 'partners.requirement.waived';

    public const string REQUIREMENT_RESET = 'partners.requirement.reset';

    /** A review round opened when the partner was sent for review (S5.01). */
    public const string REVIEW_OPENED = 'partners.review.opened';

    /** A review checklist item added or changed in a requirement set (S5.02). */
    public const string REVIEW_ITEM_SAVED = 'partners.review_item.saved';

    /** A review checklist item retired (S5.02). */
    public const string REVIEW_ITEM_RETIRED = 'partners.review_item.retired';

    /** A review round given to a reviewer, by staff or the round robin (S5.03). */
    public const string REVIEW_ASSIGNED = 'partners.review.assigned';

    /** A reviewer started a review round (S5.03). */
    public const string REVIEW_STARTED = 'partners.review.started';

    /** The first of two approvals of a partner (S5.05). */
    public const string REVIEW_FIRST_APPROVED = 'partners.review.first_approved';

    /** A partner approved and live (S5.05). */
    public const string REVIEW_APPROVED = 'partners.review.approved';

    /** A partner not accepted (S5.05). */
    public const string REVIEW_REJECTED = 'partners.review.rejected';

    /** A reviewer asked a partner to change exact tasks and fields (S5.06). */
    public const string REVIEW_CHANGES_REQUESTED = 'partners.review.changes_requested';

    /** A rejected partner went back to draft (S5.05). */
    public const string PARTNER_STARTED_AGAIN = 'partners.partner.started_again';

    /** A live partner asked for a change that waits for staff (S5.07). */
    public const string CHANGE_REQUEST_OPENED = 'partners.change_request.opened';

    /** Staff approved or declined a change request (S5.07). */
    public const string CHANGE_REQUEST_DECIDED = 'partners.change_request.decided';

    /** The partner withdrew a change request (S5.07). */
    public const string CHANGE_REQUEST_WITHDRAWN = 'partners.change_request.withdrawn';

    /** A person's role or shops changed on the Team page (S5.08). */
    public const string TEAM_CHANGED = 'partners.team.changed';

    /** A person was removed from a partner's team (S5.08). */
    public const string TEAM_REMOVED = 'partners.team.removed';

    /** A cashier's phone for code sign-in was set or cleared (S5.09). */
    public const string TEAM_PHONE_SET = 'partners.team.phone_set';

    /** A cashier signed in with a text code (S5.09). */
    public const string TEAM_PHONE_SIGN_IN = 'partners.team.phone_sign_in';
}
