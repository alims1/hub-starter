<?php
/**
 * Shared (cross-module) translation strings — English.
 *
 * Generic UI vocabulary that any module can use:
 * common buttons, generic toasts, severity words, language labels.
 *
 * A module with its own strings (say orders/lang/orders.en.php) merges
 * these defaults BEFORE its own file, so a module can override a common
 * key by defining the same key in its own file.
 *
 * Add new keys here ONLY if at least two modules will use them.
 * Don't bloat this file with module-specific phrasing — keep it tight.
 */

return [
    // ── Common buttons ────────────────────────────────────
    'btn_ok'       => 'OK',
    'btn_cancel'   => 'Cancel',
    'btn_yes'      => 'Yes',
    'btn_no'       => 'No',
    'btn_save'     => 'Save',
    'btn_close'    => 'Close',
    'btn_back'     => 'Back',
    'btn_done'     => 'Done',
    'btn_continue' => 'Continue',
    'btn_remove'   => 'Remove',
    'btn_add'      => 'Add',
    'btn_edit'     => 'Edit',
    'btn_delete'   => 'Delete',
    'btn_refresh'  => 'Refresh',

    // ── Common toasts / status ────────────────────────────
    'common_loading'        => 'Loading...',
    'common_loading_dots'   => 'Loading…',
    'common_refreshed'      => '✓ Refreshed',
    'common_processing'     => 'Processing…',
    'common_error_generic'  => 'Error',
    'common_saving'         => 'Saving…',
    'common_saved'          => 'Saved',
    'common_no_match'       => 'No match',

    // ── Severity / status words ───────────────────────────
    'severity_info'    => 'Info',
    'severity_warning' => 'Warning',
    'severity_error'   => 'Error',
    'severity_success' => 'Success',

    // ── Language switcher labels ──────────────────────────
    'lang_label'    => 'Language',
    'lang_english'  => 'English',
    'lang_spanish'  => 'Español',
];
