<?php
// --- includes/grid/printStyle.php --- ver 5.1.1 --- 2026-12-18 ---
// LICENSE: GNU GPL v2 or later. Copyright (c) 2003-2026 Danosoft ApS
// 20261218 CL/MJ SST-1166 Created. The print rules all four grid files share, so a printed list has all the rows of the page shown.

/**
 * The print rules of a datagrid. On screen the rows scroll inside a box as high as the window; on paper that box
 * was one sheet high and cut off the rest. The rules use !important because pages repeat some of the grid's own
 * styles after it.
 *
 * @return string A <style> element that only applies when the page is printed.
 */
function grid_print_style(): string
{
    return <<<STYLE
    <style>
        @media print {
            /* the order lists scroll in .datatable-search-wrapper, the others in .datatable-wrapper */
            html, body, div:has(.datatable-wrapper), .datatable-wrapper, .datatable-wrapper form, .datatable-search-wrapper {
                height: auto !important;
                max-height: none !important;
                overflow: visible !important;
            }
            .datatable {
                height: auto !important;
            }
            /* finans/kontospec.php limits tbody's height, so the pager landed on top of rows */
            .datatable tbody {
                max-height: none !important;
                overflow: visible !important;
            }
            .datatable thead {
                position: static !important;
            }
            /* a footer group is repeated on every sheet; the pager belongs after the last row only */
            .datatable tfoot {
                position: static !important;
                display: table-row-group;
            }
            /* the order lists fix the pager to the window, which put it on top of rows on every sheet */
            .datatable tfoot #footer-box {
                position: static !important;
            }
            .datatable tr {
                break-inside: avoid;
            }
            .datatable tbody tr.filler-row {
                display: none;
            }
        }
    </style>
STYLE;
}
