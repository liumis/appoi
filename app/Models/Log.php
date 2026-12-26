<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Log extends Model
{
    public const UPDATED_AT = null;

    public const ACTION_LOGIN = 'login';

    public const ACTION_LOGIN_2FA = 'login_2fa';

    public const ACTION_IP_BLOCKED = 'ip_blocked';

    public const ACTION_IMPERSONATE_START = 'impersonate_start';

    public const ACTION_IMPERSONATE_STOP = 'impersonate_stop';

    public const ACTION_ESVEIKATA_DIAGNOSES_GET = 'esveikata_get_tlk-10-am';

    public const ACTION_ESVEIKATA_PRESCRIPTIONS_GET = 'esveikata_get_medication';

    public const ACTION_ESVEIKATA_HELP_TYPES_GET = 'esveikata_get_encounter-service-type';

    public const ACTION_ESVEIKATA_ARRIVAL_EVENTS_GET = 'esveikata_get_encounter-class';

    public const ACTION_ESVEIKATA_ARRIVAL_TYPES_GET = 'esveikata_get_encounter-type';

    public const ACTION_ESVEIKATA_SERVICE_METHODS_GET = 'esveikata_get_encounter-reason';

    public const ACTION_ESVEIKATA_DIAGNOSIS_TYPES_GET = 'esveikata_get_condition-diagnosis-type';

    public const ACTION_ESVEIKATA_DIAGNOSIS_STATUSES_GET = 'esveikata_get_condition-clinical-status';

    public const ACTION_ESVEIKATA_DIAGNOSIS_VERIFICATIONS_GET = 'esveikata_get_condition-verification-status';

    public const ACTION_ESVEIKATA_DIAGNOSIS_SEVERITIES_GET = 'esveikata_get_condition-severity';

    public const ACTION_ESVEIKATA_REFERRAL_TYPES_GET = 'esveikata_get_qualification-code';

    public const ACTION_ESVEIKATA_PRESCRIPTION_TYPES_GET = 'esveikata_get_medication-prescription-type';

    public const ACTION_ESVEIKATA_ARRIVAL_CREATE = 'esveikata_send_encounter';

    public const ACTION_ESVEIKATA_ARRIVAL_CODE = 'esveikata_arrival_code';

    public const ACTION_ESVEIKATA_DOCUMENT_SEND = 'esveikata_send_document';

    public const ACTION_ESVEIKATA_DOCUMENT_SIGN = 'esveikata_sign_document';

    public const ACTION_ESVEIKATA_DOCUMENT_GET = 'esveikata_get_document';

    public const ACTION_ESVEIKATA_ENCOUNTER_GET = 'esveikata_get_encounter';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'username',
        'action',
        'success',
        'ip',
        'user_agent',
        'context',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'success' => 'boolean',
            'context' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
