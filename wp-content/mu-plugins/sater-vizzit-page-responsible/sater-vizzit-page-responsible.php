<?php
/**
 * Plugin Name: Säter Vizzit: Sidansvariga
 * Description: Sidansvariga (redaktör, innehållsansvarig, nodansvarig) på sidor, valda bland sajtens användare eller som fri e-post. Vizzit Analytics läser e-posten via get_field() när metadata är aktiverat under Tree Structure.
 * Version: 1.1.0
 * Author: Säter kommun
 * License: MIT
 * Requires PHP: 8.0
 */

declare(strict_types=1);

if (!defined('ABSPATH')) {
    exit;
}

/** slug => [label, required] */
const SATER_VIZZIT_ROLES = [
    'redaktor' => ['Redaktör', true],
    'innehallsansvarig' => ['Innehållsansvarig', true],
    'nodansvarig' => ['Nodansvarig', false],
];

const SATER_VIZZIT_OTHER = 'other';

add_action('acf/init', function (): void {
    // Vizzit is only activated on the main site; skip sites where it would not be sent anywhere.
    if (!class_exists('Vizzit_Analytics_Core')) {
        return;
    }

    $fields = [];

    foreach (SATER_VIZZIT_ROLES as $slug => [$label, $required]) {
        $selectKey = "field_sater_vizzit_{$slug}_epost";

        // Stores a user ID or SATER_VIZZIT_OTHER; formatted to an email address for get_field().
        $fields[] = [
            'key' => $selectKey,
            'label' => $label,
            'name' => "vizzit_{$slug}_epost",
            'type' => 'select',
            'required' => (int) $required,
            'allow_null' => 1,
            'ui' => 1,
            'choices' => [],
            'instructions' => $slug === 'nodansvarig' ? 'Skickas inte till Vizzit ännu.' : '',
        ];

        $fields[] = [
            'key' => "field_sater_vizzit_{$slug}_annan_epost",
            'label' => 'E-post',
            'name' => "vizzit_{$slug}_annan_epost",
            'type' => 'email',
            'required' => (int) $required,
            'conditional_logic' => [[[
                'field' => $selectKey,
                'operator' => '==',
                'value' => SATER_VIZZIT_OTHER,
            ]]],
        ];

        add_filter("acf/load_field/key={$selectKey}", 'sater_vizzit_user_choices');

        add_filter("acf/format_value/key={$selectKey}", function ($value, $postId) use ($slug) {
            if ($value === SATER_VIZZIT_OTHER) {
                return (string) get_post_meta((int) $postId, "vizzit_{$slug}_annan_epost", true);
            }

            $user = is_numeric($value) ? get_userdata((int) $value) : false;

            return $user ? $user->user_email : '';
        }, 10, 2);
    }

    acf_add_local_field_group([
        'key' => 'group_sater_vizzit_responsible',
        'title' => 'Sidansvariga (Vizzit)',
        'fields' => $fields,
        'location' => [
            [
                [
                    'param' => 'post_type',
                    'operator' => '==',
                    'value' => 'page',
                ],
            ],
        ],
        'position' => 'side',
        'menu_order' => 0,
    ]);
});

function sater_vizzit_user_choices(array $field): array
{
    if (!is_admin()) {
        return $field;
    }

    $choices = [SATER_VIZZIT_OTHER => 'Annan person...'];

    $users = get_users([
        'blog_id' => get_current_blog_id(),
        'orderby' => 'display_name',
        'fields' => ['ID', 'display_name', 'user_email'],
    ]);

    foreach ($users as $user) {
        $choices[$user->ID] = "{$user->display_name} ({$user->user_email})";
    }

    $field['choices'] = $choices;

    return $field;
}
