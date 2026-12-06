# Settings UI consistency

New settings pages follow the existing settings design in
`systemdata/settingsSection.php`, `includes/settings/components.php` and
`css/unified-components.css`. Boolean choices use `st-switch`, never a Ja/Nej
or on/off dropdown. Use the existing `st-field`, `st-tx`, `st-ctl`, `st-sect`
and `st-card` layout, including its spacing and responsive behaviour.

Reuse `javascript/settingsSection.js` for switches, change indicators,
undo and the save bar. Preserve the existing save endpoint and its validation.
Put requested question-mark help to the right of the control, including on
small screens, and use the shared `st-qhelp` appearance and theme tokens.

The owner corrected recurring invoicing twice on 5 December 2026: making a
native dropdown white was insufficient; the page must use the same controls
and layout as the other settings pages. Inspect those components before
implementing a settings UI instead of creating separate styling.

`ReinvoicingSettingsTest` checks that all seven boolean controls are switches
and that switching them off saves and reloads zero without creating invoices.
