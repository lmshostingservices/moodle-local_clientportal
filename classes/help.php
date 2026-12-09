<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_clientportal;

/**
 * Help guides for client staff, in the same order as the tutorial video.
 *
 * Each guide has a screenshot in pix/help and pins as [left, top, width, height] in percent of the image.
 * Titles, steps and pin labels are language strings (help_<id>, help_<id>_desc, help_<id>_pin<n>).
 *
 * @package    local_clientportal
 * @copyright  2026 LMS Hosting Services
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class help {
    /** @var string[] Chapter keys in order. */
    public const CHAPTERS = [
        'start', 'dashboard', 'learners', 'groups', 'reports', 'certificates', 'onboarding', 'compliance', 'procedures',
        'tickets', 'pathways',
        'coursebuilder', 'marking', 'team', 'privacy',
    ];

    /** @var array Guides keyed by id, in order. */
    public const GUIDES = [
        'portal' => ['chapter' => 'start', 'shot' => 'm_dash', 'managers' => false, 'needs' => '',
            'pins' => [[2.3, 1.8, 24.2, 4.1], [2.2, 7.1, 42.8, 4.2]]],
        'dashboard' => ['chapter' => 'dashboard', 'shot' => 'm_dash', 'managers' => false, 'needs' => '',
            'pins' => [[2.3, 18.6, 15.0, 10.6], [34.5, 18.6, 15.0, 10.6], [66.6, 18.6, 15.0, 10.6]]],
        'dashcourses' => ['chapter' => 'dashboard', 'shot' => 'm_dash', 'managers' => false, 'needs' => '',
            'pins' => [[3.8, 32.7, 4.8, 1.8], [3.8, 63.1, 11.8, 1.8], [52.2, 63.1, 4.2, 1.8]]],
        'dashgroup' => ['chapter' => 'dashboard', 'shot' => 'm_dash_group', 'managers' => false, 'needs' => '',
            'pins' => [[85.4, 13.5, 12.3, 3.4]]],
        'learners' => ['chapter' => 'learners', 'shot' => 'm_learners', 'managers' => false, 'needs' => '',
            'pins' => [[24.7, 24.5, 9.2, 3.7], [81.1, 25.6, 7.9, 1.6]]],
        'bulk' => ['chapter' => 'learners', 'shot' => 'm_bulk', 'managers' => false, 'needs' => '',
            'pins' => [[59.0, 86.2, 8.8, 3.4]]],
        'addlearner' => ['chapter' => 'learners', 'shot' => 'm_addlearner', 'managers' => true, 'needs' => 'addlearners',
            'pins' => [[2.8, 23.1, 94.3, 13.5], [2.8, 46.8, 94.3, 2.6], [2.8, 50.9, 94.3, 3.5], [27.3, 78.8, 8.8, 3.5]]],
        'signincard' => ['chapter' => 'learners', 'shot' => 'm_signincard', 'managers' => true, 'needs' => 'addlearners',
            'pins' => [[5.4, 30.8, 46.0, 15.1], [5.4, 47.0, 10.0, 3.5]]],
        'learner' => ['chapter' => 'learners', 'shot' => 'm_learner', 'managers' => false, 'needs' => '',
            'pins' => [[19.0, 32.1, 8.8, 3.7], [27.8, 32.1, 12.2, 3.7], [63.2, 32.1, 5.6, 3.7]]],
        'activities' => ['chapter' => 'learners', 'shot' => 'm_activities', 'managers' => false, 'needs' => '',
            'pins' => [[3.8, 59.4, 5.5, 1.8], [57.4, 62.7, 29.9, 3.7]]],
        'learnercert' => ['chapter' => 'learners', 'shot' => 'm_learner_cert', 'managers' => false, 'needs' => '',
            'pins' => [[80.8, 53.1, 15.8, 4.7], [80.8, 45.5, 15.8, 4.7]]],
        'groups' => ['chapter' => 'groups', 'shot' => 'm_groups', 'managers' => false, 'needs' => '',
            'pins' => [[2.4, 25.5, 40.6, 6.0], [43.0, 21.7, 15.5, 3.7]]],
        'groupnew' => ['chapter' => 'groups', 'shot' => 'm_group_new', 'managers' => false, 'needs' => '',
            'pins' => [[3.8, 20.1, 6.5, 2.8], [3.8, 25.0, 6.2, 2.8]]],
        'groupmembers' => ['chapter' => 'groups', 'shot' => 'm_group_members', 'managers' => false, 'needs' => '',
            'pins' => [[3.8, 23.0, 9.2, 1.8], [52.2, 23.0, 12.2, 1.8]]],
        'report' => ['chapter' => 'reports', 'shot' => 'm_report', 'managers' => false, 'needs' => '',
            'pins' => [[2.4, 24.5, 7.3, 3.7]]],
        'reportfilter' => ['chapter' => 'reports', 'shot' => 'm_report_course', 'managers' => false, 'needs' => '',
            'pins' => [[3.8, 19.8, 12.3, 3.4], [89.1, 13.5, 8.6, 3.4], [80.5, 13.5, 8.0, 3.4]]],
        'certs' => ['chapter' => 'certificates', 'shot' => 'm_certs', 'managers' => false, 'needs' => '',
            'pins' => [[87.8, 29.3, 6.0, 2.8], [83.3, 13.5, 14.4, 3.4]]],
        'onboarding' => ['chapter' => 'onboarding', 'shot' => 'm_onboarding', 'managers' => true, 'needs' => 'any',
            'pins' => [[2, 18.3, 96, 11.4], [91.1, 42.2, 3.8, 3.6], [71.9, 60.5, 15.5, 2.9]]],
        'onboardform' => ['chapter' => 'onboarding', 'shot' => 'm_onboard_form', 'managers' => true, 'needs' => 'any',
            'pins' => [[2.5, 34.2, 94.9, 4.2], [3.5, 55, 93.1, 31.5], [3.5, 86.5, 93.1, 8.4]]],
        'learnerrole' => ['chapter' => 'onboarding', 'shot' => 'm_learner_role', 'managers' => false, 'needs' => 'matrix',
            'pins' => [[2.1, 18.4, 95.8, 13.4], [2, 32.8, 47.6, 22.1], [50.4, 32.8, 47.6, 22.1]]],
        'duetraining' => ['chapter' => 'compliance', 'shot' => 'm_duetraining', 'managers' => false, 'needs' => '',
            'pins' => [[1.8, 23.4, 96.3, 11.7], [1.8, 36.1, 96.3, 4.6], [47.4, 43.4, 12.4, 5.9], [88, 44.4, 8, 3.9],
                [81.2, 13, 8.9, 4.6]]],
        'rules' => ['chapter' => 'compliance', 'shot' => 'm_rules', 'managers' => true, 'needs' => '',
            'pins' => [[89.9, 13, 8.3, 4.6], [1.9, 30.2, 96.2, 9.1], [80.8, 32.8, 6.3, 3.9]]],
        'ruleform' => ['chapter' => 'compliance', 'shot' => 'm_ruleform', 'managers' => true, 'needs' => '',
            'pins' => [[3.3, 24.9, 93.4, 14.8], [3.3, 39.3, 93.4, 31.1], [3.3, 70, 93.4, 28]]],
        'procedures' => ['chapter' => 'procedures', 'shot' => 'm_procedures', 'managers' => false, 'needs' => 'procedures',
            'pins' => [[86.1, 13.6, 11.6, 3.5], [2.4, 35.3, 25.2, 5.8], [54, 35.3, 15.3, 5.8], [69.3, 35.3, 28.3, 5.8]]],
        'procadd' => ['chapter' => 'procedures', 'shot' => 'm_procform', 'managers' => true, 'needs' => 'procedures',
            'pins' => [[2.8, 24.9, 94.3, 3.9], [2.8, 41, 94.3, 3.9], [2.8, 46.4, 94.3, 4.2], [2.8, 55.9, 94.3, 3.9]]],
        'procpublish' => ['chapter' => 'procedures', 'shot' => 'm_procpublish', 'managers' => true, 'needs' => 'procedures',
            'pins' => [[2.8, 27.9, 94.3, 3.9], [2.8, 33.2, 94.3, 8.3], [2.8, 43, 94.3, 3.9], [2.8, 48.4, 94.3, 45.1]]],
        'procrule' => ['chapter' => 'procedures', 'shot' => 'm_procrule', 'managers' => true, 'needs' => 'procedures',
            'pins' => [[2.8, 31.7, 94.3, 3.9], [2.8, 37.1, 94.3, 3.9], [2.8, 42.4, 94.3, 3.9], [2.8, 57.9, 94.3, 3.9]]],
        'procreport' => ['chapter' => 'procedures', 'shot' => 'm_procreport', 'managers' => false, 'needs' => 'procedures',
            'pins' => [[2.3, 27.1, 95.4, 10.5], [20.2, 51.8, 18.2, 4.3], [49.7, 51.8, 28.2, 4.3], [89.3, 13.6, 8.4, 3.5],
                [41.8, 13.6, 14.5, 3.5]]],
        'procmatrix' => ['chapter' => 'procedures', 'shot' => 'm_procmatrix', 'managers' => false, 'needs' => 'procedures',
            'pins' => [[2.4, 32.5, 95.2, 3.7], [2.4, 36.2, 95.2, 4.3], [89.4, 13.6, 8.3, 3.5]]],
        'learnerread' => ['chapter' => 'procedures', 'shot' => 'l_readproc', 'managers' => false, 'needs' => 'procedures',
            'pins' => [[22.8, 21.4, 70.8, 8.3], [24.1, 41.3, 68.2, 2.2], [24.1, 50.4, 9.7, 3.9]]],
        'tickets' => ['chapter' => 'tickets', 'shot' => 'm_tickets', 'managers' => false, 'needs' => 'tickets',
            'pins' => [[2.3, 24.2, 95.4, 3.3], [2.3, 28.9, 95.4, 10.5], [65.5, 49.1, 14.5, 4.8], [87.6, 13.6, 10.1, 3.5],
                [63.4, 13.6, 14.6, 3.5]]],
        'tickettypes' => ['chapter' => 'tickets', 'shot' => 'm_tickettypes', 'managers' => true, 'needs' => 'tickets',
            'pins' => [[2.3, 31.9, 95.4, 37.3], [81.9, 41.6, 5.9, 2.9], [2.3, 70.8, 95.4, 27.7]]],
        'ticketrule' => ['chapter' => 'tickets', 'shot' => 'm_ticketrule', 'managers' => true, 'needs' => 'tickets',
            'pins' => [[2.8, 31.7, 94.3, 3.9], [2.8, 37.1, 94.3, 3.9], [2.8, 42.4, 94.3, 8.3], [2.8, 52.3, 94.3, 3.9]]],
        'ticketcheck' => ['chapter' => 'tickets', 'shot' => 'm_verify', 'managers' => false, 'needs' => 'verify',
            'pins' => [[1.5, 36.7, 48.5, 31.9], [50.9, 36.7, 46.7, 18.9], [52.8, 56.5, 20.2, 1.9], [50.9, 58.9, 4.8, 2.9],
                [50.9, 62.5, 27.7, 2.9]]],
        'ticketadd' => ['chapter' => 'tickets', 'shot' => 'm_ticketadd', 'managers' => false, 'needs' => 'addtickets',
            'pins' => [[2.8, 11.1, 94.3, 8.3], [2.8, 20.9, 94.3, 3.9], [2.8, 37.3, 94.3, 4.2], [2.8, 43, 94.3, 30]]],
        'ticketexpiry' => ['chapter' => 'tickets', 'shot' => 'm_calendar', 'managers' => false, 'needs' => 'tickets',
            'pins' => [[2.3, 28.1, 95.4, 3.9], [2.3, 31.9, 95.4, 16.9]]],
        'ticketblock' => ['chapter' => 'tickets', 'shot' => 'm_typeform', 'managers' => true, 'needs' => 'tickets',
            'pins' => [[2.8, 24.3, 94.3, 3.9], [2.8, 29.6, 94.3, 3.9], [2.8, 35, 94.3, 8.5], [2.8, 45, 94.3, 3.9],
                [2.8, 50.3, 94.3, 8.5]]],
        'ticketmissing' => ['chapter' => 'tickets', 'shot' => 'm_missing', 'managers' => false, 'needs' => 'tickets',
            'pins' => [[48.9, 38.7, 20.3, 4.8], [83.5, 38.7, 14.1, 4.8]]],
        'learnertickets' => ['chapter' => 'tickets', 'shot' => 'l_mytickets', 'managers' => false, 'needs' => 'tickets',
            'pins' => [[45.2, 21.9, 32.2, 8.4], [88.7, 21.9, 8.3, 8.4], [22.8, 43.7, 74.2, 3.9]]],
        'learnerupload' => ['chapter' => 'tickets', 'shot' => 'l_upload', 'managers' => false, 'needs' => 'tickets',
            'pins' => [[22.8, 11.1, 74.2, 6.4], [22.8, 43.8, 74.2, 27.8]]],
        'verifiers' => ['chapter' => 'tickets', 'shot' => 'm_team25', 'managers' => true, 'needs' => 'tickets',
            'pins' => [[79.5, 22.5, 15, 3.7]]],
        'csettings' => ['chapter' => 'compliance', 'shot' => 'm_csettings', 'managers' => true, 'needs' => '',
            'pins' => [[2.8, 34.8, 94.3, 3.9], [2.8, 45.6, 94.3, 6.1], [2.8, 63.2, 94.3, 3.9], [2.8, 68.6, 94.3, 3.9]]],
        'compliance' => ['chapter' => 'compliance', 'shot' => 'm_compliance', 'managers' => false, 'needs' => 'matrix',
            'pins' => [[1.8, 23.4, 96.3, 11.7], [3.3, 37.3, 56.1, 4.6], [1.9, 42, 96.2, 6], [89.2, 13, 8.9, 4.6]]],
        'pathways' => ['chapter' => 'pathways', 'shot' => 'm_pathways', 'managers' => false, 'needs' => 'pathways',
            'pins' => [[2, 30.9, 31.5, 30.5], [79.2, 18.3, 18.8, 11.4]]],
        'pathwaypeople' => ['chapter' => 'pathways', 'shot' => 'm_pathway', 'managers' => false, 'needs' => 'pathways',
            'pins' => [[3.5, 6.4, 93.1, 18.7], [67.6, 37.5, 23.1, 3.6], [3.5, 78.2, 93.1, 9.5]]],
        'courses' => ['chapter' => 'coursebuilder', 'shot' => 'm_courses', 'managers' => true, 'needs' => 'clientcourses',
            'pins' => [[89.1, 13.2, 8.9, 4.2], [2, 30.9, 22.9, 36.7], [25.8, 35.5, 72.2, 7.6]]],
        'newcourse' => ['chapter' => 'coursebuilder', 'shot' => 'm_newcourse', 'managers' => true, 'needs' => 'clientcourses',
            'pins' => [[2.5, 19.9, 94.9, 4.2], [2.5, 34.7, 94.9, 4.2], [2.5, 62.5, 94.9, 3.1]]],
        'coursemanage' => ['chapter' => 'coursebuilder', 'shot' => 'm_coursemanage', 'managers' => true, 'needs' => 'clientcourses',
            'pins' => [[2, 29.1, 47.6, 46.2], [50.4, 29.1, 47.6, 46.2], [70.9, 13.2, 9.3, 4.2]]],
        'marking' => ['chapter' => 'marking', 'shot' => 'm_marking', 'managers' => false, 'needs' => 'marking',
            'pins' => [[2, 17.5, 96, 9.5], [87.6, 33.8, 4.4, 3.6]]],
        'trainers' => ['chapter' => 'marking', 'shot' => 'm_trainers', 'managers' => true, 'needs' => 'marking',
            'pins' => [[70.6, 22.1, 17.8, 4.5], [3.5, 56.3, 93.1, 6.8]]],
        'team' => ['chapter' => 'team', 'shot' => 'm_team', 'managers' => true, 'needs' => '',
            'pins' => [[3.8, 19.3, 7.1, 1.8], [3.8, 42.4, 6.7, 1.8]]],
        'private' => ['chapter' => 'privacy', 'shot' => 'm_private', 'managers' => false, 'needs' => '',
            'pins' => [[4.5, 29.6, 51.3, 2.1]]],
    ];

    /**
     * Guides this person can see.
     *
     * @param scope $scope
     * @return array
     */
    public static function guides(scope $scope): array {
        $out = [];
        foreach (self::GUIDES as $id => $guide) {
            // Adding learners is for managers, and representatives when the site allows it.
            $repadds = $guide['needs'] === 'addlearners' && newlearner::can_add($scope);
            if ($guide['managers'] && !$scope->is_manager() && !$repadds) {
                continue;
            }
            // Trainers only use their courses and marking.
            if ($scope->is_trainer() && !in_array($guide['chapter'], ['coursebuilder', 'marking'], true)) {
                continue;
            }
            if (!self::installed($guide['needs'], $scope)) {
                continue;
            }
            // Marking is for the people who see the Marking tab: managers, trainers and assessors.
            if ($guide['needs'] === 'marking' && !$scope->is_manager() && !$scope->is_trainer() && !$scope->is_assessor()) {
                continue;
            }
            $out[$id] = $guide;
        }
        return $out;
    }

    /**
     * Is what a guide needs installed?
     *
     * @param string $needs ''|matrix|pathways|any|clientcourses|marking|addlearners
     * @param scope $scope
     * @return bool
     */
    protected static function installed(string $needs, scope $scope): bool {
        return match ($needs) {
            'clientcourses' => courses::has($scope->client, courses::FEATURE_COURSES),
            'marking' => courses::has($scope->client, courses::FEATURE_TEACHERS) ||
                courses::has($scope->client, courses::FEATURE_ASSESSORS),
            'matrix' => integration\matrix::available(),
            'pathways' => integration\pathways::available(),
            'any' => integration\matrix::available() || integration\pathways::available(),
            'addlearners' => $scope->support || newlearner::can_add($scope),
            'procedures' => clientsettings::procedures($scope->client),
            'tickets' => clientsettings::tickets($scope->client),
            'verify' => clientsettings::tickets($scope->client) && ($scope->support || $scope->can_verify()),
            'addtickets' => clientsettings::tickets($scope->client) && ($scope->support || $scope->can_add_tickets()),
            default => true,
        };
    }
}
