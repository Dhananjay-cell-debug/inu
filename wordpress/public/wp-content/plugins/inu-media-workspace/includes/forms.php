<?php
/**
 * The forms the site has.
 *
 * Today there is exactly one - Let's talk, the enquiry form on /lets-talk
 * (the same page also answers at /contact).
 * The registry is a list rather than a special case on purpose: the moment a
 * second form exists (a careers form, a callback request, a brochure download)
 * it is one entry here, and it immediately appears in the Enquiries filter, in
 * the reference prefixes and in the detail screen with no other change.
 *
 * `fields` is the display order and the human name for each payload key. A key
 * that arrives from the site but is not listed here still shows on the detail
 * screen, under its own key - a new field on the front end is never silently
 * dropped.
 */

defined('ABSPATH') || exit;

function ww_ws_forms() {
    $forms = array(
        'lets-talk' => array(
            'label'       => "Let's talk",
            'plural'      => "Let's talk enquiries",
            'prefix'      => 'ENQ',
            'route'       => '/lets-talk',
            'tracked'     => true, // gets a status pipeline
            'name_field'  => 'name',
            'email_field' => 'email',
            'phone_field' => 'phone',
            // The build's own hidden field. Real people leave it empty.
            'honeypot'    => 'company',
            'fields'      => array(
                'name'        => 'Name',
                'email'       => 'Email',
                'phone'       => 'Phone',
                'brand'       => 'Company / brand',
                // Payload keys arrive lower-cased (sanitize_key).
                'projecttype' => 'Project type',
                'message'     => 'About the project',
            ),
        ),
    );

    /**
     * Adding a form later.
     *
     * add_filter('ww_ws_forms', function ($forms) {
     *     $forms['careers'] = array( ...same shape... );
     *     return $forms;
     * });
     */
    return apply_filters('ww_ws_forms', $forms);
}

function ww_ws_form($id) {
    $forms = ww_ws_forms();
    return isset($forms[$id]) ? $forms[$id] : null;
}

/** The filter list on the Enquiries screen: "Every form" plus one per form. */
function ww_ws_form_options() {
    $options = array();
    foreach (ww_ws_forms() as $id => $form) {
        $options[$id] = $form['label'];
    }
    return $options;
}

/** Human label for a payload key, falling back to the key made readable. */
function ww_ws_field_label($form_id, $key) {
    $form = ww_ws_form($form_id);
    if ($form && isset($form['fields'][$key])) {
        return $form['fields'][$key];
    }
    return ucfirst(str_replace(array('_', '-'), ' ', $key));
}

/**
 * The payload in the order the form declares, with anything unexpected
 * appended rather than discarded.
 */
function ww_ws_ordered_payload($form_id, array $payload) {
    $form   = ww_ws_form($form_id);
    $known  = $form ? array_keys($form['fields']) : array();
    $out    = array();

    foreach ($known as $key) {
        if (isset($payload[$key]) && '' !== trim((string) $payload[$key])) {
            $out[$key] = $payload[$key];
        }
    }
    foreach ($payload as $key => $value) {
        if (!isset($out[$key]) && '' !== trim((string) $value)) {
            $out[$key] = $value;
        }
    }
    return $out;
}
