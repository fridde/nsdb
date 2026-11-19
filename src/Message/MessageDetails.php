<?php

namespace App\Message;

use App\Settings;
use Carbon\Carbon;
use Carbon\CarbonInterval;

class MessageDetails
{
    public const string SUBJECT_VISIT_CONFIRMATION = 'visit_confirmation';
    public const string SUBJECT_INCOMPLETE_PROFILE = 'incomplete_profile';
    public const string SUBJECT_FIRST_VISIT = 'first_visit';
    public const string SUBJECT_VISITS_ADDED = 'visits_added';
    public const string SUBJECT_SCHOOL_ADMIN_REQUEST = 'school_admin_request';

    public const array TYPES = [
        self::SUBJECT_VISIT_CONFIRMATION,
        self::SUBJECT_INCOMPLETE_PROFILE,
        self::SUBJECT_FIRST_VISIT,
        self::SUBJECT_VISITS_ADDED,
        self::SUBJECT_SCHOOL_ADMIN_REQUEST
    ];

    public function __construct(
        private readonly Settings $settings
    )
    {
    }

    public function getTempRecordsPath(string $name): string
    {
        return $this->settings->getProjectDir() . '/var/temp_records/' . $name . '.txt';
    }

    public function getImmunityTresholdDate(): Carbon
    {
        return Carbon::today()->sub(CarbonInterval::create(
            $this->settings->get('user_reminder.immunity_time'))
        );
    }

    public function getAnnoyanceTresholdDate(string $subject): Carbon
    {
        return Carbon::today()->sub(CarbonInterval::create(
            $this->settings->get('user_reminder.annoyance_interval.' . $subject))
        );
    }

    public static function getVarNameForExtraInfo(string $subject): string
    {
        return match ($subject) {
            self::SUBJECT_FIRST_VISIT, self::SUBJECT_VISITS_ADDED, self::SUBJECT_VISIT_CONFIRMATION => 'visits',
            default => 'extra'
        };
    }

    public function translateSubject(string $original, bool $verbalize = true): string
    {
        $subjects = $this->settings->get('mail_subjects');
        if (!$verbalize) {
            $subjects = array_flip($subjects);
        }

        return $subjects[$original];
    }


}