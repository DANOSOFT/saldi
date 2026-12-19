<?php
//
#..includes/grid.php
######################### >>>>>>>Notice before editing this file<<<<<<###############
//
// This file contains the core logic for creating and managing data grids on Saldi.
// If you have a specific logic or feature you want to implement just for a single file, please consider the following before making changes:
// 1. If the logic is specific to a single page, consider implementing it directly in that page's PHP file instead of here.
// 2. If the logic is related to data manipulation or retrieval, consider creating a separate function in a relevant file and then calling that function from the page where it's needed.   
// This approach helps keep the grid.php file focused on its core responsibility of managing data grids, while allowing for flexibility and separation of concerns in the application.
#P.S If you are very sure the logic you want to implement is generic and can be reused across multiple pages, then you can consider adding it here, but please ensure to properly document it and ensure it does not introduce unnecessary complexity to the grid management logic.
//ensure to test it on these pages after implementation: 
/*
debitor/debitor.php, debitor/productLookup.php, debitor/debitor_kommission.php, debitor/debitorkort.php, debitor/debitor_historik.php
lager/lister/indkøb.php, lager/lister/vareliste.php, lager/lister/ordrestatus.php, lager/lister/serialnumber.php
includes/grid.php, finans/kontospec.php, finans/kassekladde.php, finans/regnskab.php, finans/budget.php
finans/kladdeliste.php, systemdata/kontoplan.php, kreditor/kreditor.php, kreditor/productLookup.php, kreditor/orderIncludes/dropshipping.php, etc.
Regards:) 20260220 LOE
20260513 PK - Added class="navbutton" to the navigation buttons with svg, as those buttons were too high compared to the page selector buttons
*/
// 20260620 MJ Recover from invalid saved datatable setup so stale user grid state does not block page loading.
// 20260817 Sawaneh Sort descending columns NULLS LAST, honor defaultSortDirection on
//                  first header click and validate the request-sourced sort value.
// 20260910 CDX/PHR Preserve a literal zero search in both row and count queries.
// 20260911 LOE SD-686: grid filter defaults declared with "checked" are honoured.
// 20260911 LOE SD-685: filter selections are keyed, column setup follows the code.
// 20260916 LOE SD-685: a legacy stored header is kept as a rename unless the code produces it.
// 20260916 LOE SD-685: escape tabel_id in the column/filter setup UPDATEs (review follow-up).
// 20260916 CDX/LH Reject unknown or malformed sort fields before building grid SQL.
// 20260919 MJ Escape the request-derived values written into HTML attributes: the per-column
//                  search term, sort, menu and offset all came straight from $_GET and were
//                  interpolated unescaped. The search term is also persisted to
//                  datatables.search_setup, so it was stored as well as reflected.
// 20260923 LOE SD-685 review: a setup saved before the visibility flags is normalised when the grid loads.
// 20260925 CL/NTR DEFAULT_GENERATE_SEARCH(): escape a text-column search term's own '%'/'_' via
//                 the new db_escape_like_pattern() before wrapping it in ILIKE '%...%', so a lone
//                 wildcard character no longer matches (almost) every row.
// 20261006 CL/NTR Made the grid action-menu and its Redigér submenu triggers native type="button" buttons that
//                 open on focus as well as hover.
// 20261110 CL/MMR SST-990 grid_html() decodes HTML entities before escaping, so a legacy tekster row such as "Bem&aelig;rkning" shows as "Bemærkning" instead of the code.
//                 A stored legacy header is matched against the code's texts in decoded form.
// 20261113 CL/LH SST-990 review: the kolonner editor's own header and description inputs use grid_html_exact(), so a saved text round-trips unchanged.
//                Only displayed texts are decoded, including the placeholders of a column added since the setup.
// 20261124 CL/ASR Header only: the two blank lines at the top of the editing notice are now // lines; no code change.
// 20261125 CDX/NTR Escape all text and dropdown cell values with the shared grid text helper before rendering.
// 20261126 CDX/NTR Pass the database encoding when preparing text and search highlighting.
// 20261130 CL/LH create_datagrid() takes 'printAll' in $grid_data, so a print view lists every row on one page.
//                The print view ignores the saved search and renders no form, search row, sorting or pager (render_print_datagrid()).
//                The user's saved search, page size, offset and sorting stay as they are.
//                A print view also ignores clear_grid, menu and search requests and saves or resets no scroll position.
// 20261218 CL/MJ SST-1166 The print rules come from grid/printStyle.php, so a printed list has all the rows of the page shown.
######################### >>>>>>>EndNotice<<<<<<<<<<<<##############################
include_once(__DIR__ . '/grid/text.php');
include_once(__DIR__ . '/grid/printStyle.php');

/**
 * Extracts values from a specific column in a multi-dimensional array.
 *
 * This function mimics PHP's built-in array_column function for PHP 5.
 *
 * @param array $array The input array.
 * @param mixed $column_key The column key whose values will be extracted.
 * @param mixed|null $index_key (Optional) The column key to use as the index.
 * @return array The resulting array containing extracted values.
 */
function array_column_php5($array, $column_key, $index_key = null) {
    $result = [];

    foreach ($array as $row) {
        if (is_array($row)) {
            // Get the value of the column
            $value = isset($row[$column_key]) ? $row[$column_key] : null;

            // If an index key is provided, use it to index the result array
            if ($index_key !== null && isset($row[$index_key])) {
                $result[$row[$index_key]] = $value;
            } else {
                $result[] = $value;
            }
        }
    }

    return $result;
}


/**
 * Default value getter function.
 *
 * Formats numeric values based on the column definition.
 *
 * @param mixed $value The value to format.
 * @param array $row The row data.
 * @param array $column The column definition.
 * @return mixed The formatted value.
 */
function DEFAULT_VALUE_GETTER($value, $row, $column) {
    if ($column["type"] == "number") {
        return dkdecimal($value, $column['decimalPrecision']);
    }

    return $value;
}

/**
 * Default cell renderer function.
 *
 * Wraps a value in an HTML table cell with alignment.
 *
 * @param mixed $value The cell value.
 * @param array $row The row data.
 * @param array $column The column definition (must include 'align').
 * @return string The rendered HTML table cell.
 */
function DEFAULT_CELL_RENDERE($value, $row, $column) {
    // The stored per-user column setup supplies align, so it reaches this default
    // renderer exactly as it reaches the header row and the column editor - and here it
    // runs once per data row. Whitelisted rather than escaped: this sits inside
    // align='...', where escaping alone still lets a value close the attribute.
    return "<td align='" . grid_align($column['align'] ?? '') . "'>{$value}</td>";
}

/**
 * Generates a search query condition for a given column and term.
 *
 * This function helps construct SQL conditions for search functionality.
 *
 * @param array $column The column definition (must include 'type', 'field', and 'sqlOverride').
 * @param string $term The search term.
 * @return string The generated SQL condition.
 */
function DEFAULT_GENERATE_SEARCH($column, $term) {
    $field = $column['sqlOverride'] == '' ? $column['field'] : $column['sqlOverride'];

    switch ($column["type"]) {
        case 'text':
            // 20260925 CL/NTR - escape the term's own '%'/'_' before db_escape_string()'s quote-escaping
            // and the '%...%' wrap, so a lone wildcard character in a text-column search no longer acts
            // as a SQL wildcard and matches (almost) every row - see db_escape_like_pattern()'s own
            // comment in includes/db_query.php.
            $likeTerm = db_escape_string(db_escape_like_pattern($term));
            return "{$field} ILIKE '%$likeTerm%'";
        case 'number':
            # Check for number range
            if (strstr($term, ':')) {
                list($num1, $num2) = explode(":", $term, 2);
                return "round({$field}::numeric, {$column['decimalPrecision']}) >= '".usdecimal($num1)."' 
                        AND 
                        round({$field}::numeric, {$column['decimalPrecision']}) <= '".usdecimal($num2)."'";
            } else {
                $term = usdecimal($term);
                return "round({$field}::numeric, {$column['decimalPrecision']}) >= $term 
                        AND 
                        round({$field}::numeric, {$column['decimalPrecision']}) <= $term";
            }
        default:
            return "1=1";
    }
}


/**
 * Default column properties for a data grid.
 *
 * This array defines the default settings for a column, which can be overridden per column.
 * These properties control sorting, searching, rendering, and alignment.
 *
 * @var array $defaultValues
 */
$defaultValues = [
    /**
     * The field name that gets picked from the provided SQL query.
     * Use the '{columnName} AS {field}' syntax.
     *
     * @var string
     */
    'field' => '',

    /**
     * The field name displayed to the end user.
     *
     * @var string
     */
    'headerName' => '',

    /**
     * The datatype of the column.
     * Supported values: 'text', 'number', 'date'.
     * Determines the type of filtering and rendering applied.
     *
     * @var string
     */
    'type' => 'text',

    /**
     * The width of the column in fractions.
     * This is used for flexible column sizing.
     *
     * @var string
     */
    'width' => '1',

    /**
     * A description of the data in the column displayed to the user.
     *
     * @var string
     */
    'description' => '',

    /**
     * Defines if the column can be sorted by the user.
     *
     * @var bool
     */
    'sortable' => true,

    /**
     * Defines if the column can be searched by the user.
     *
     * @var bool
     */
    'searchable' => true,

    /**
     * A function that retrieves the display value for a cell.
     * It takes the value, row, and column properties as parameters.
     *
     * @var callable
     */
    'valueGetter' => function ($value, $row, $column) {
        return DEFAULT_VALUE_GETTER($value, $row, $column);
    },

    /**
     * A function that renders the value in the cell.
     * Can be used to format or transform the value before display.
     *
     * @var callable
     */
    'render' => function ($value, $row, $column) {
        return DEFAULT_CELL_RENDERE($value, $row, $column);
    },

    /**
     * A function that generates the search condition used in the WHERE SQL statement.
     * It takes the column and search term as parameters.
     *
     * @var callable
     */
    'generateSearch' => function ($column, $term) {
        return DEFAULT_GENERATE_SEARCH($column, $term);
    },

    /**
     * A different column identifier to use for search and sorting.
     * Useful if the column is a generated or calculated field.
     *
     * @var string
     */
    'sqlOverride' => '',

    /**
     * The alignment of the column ('left', 'center', 'right').
     *
     * @var string
     */
    'align' => 'left',

    /**
     * Determines if this column is the default sorting column.
     *
     * @var bool
     */
    'defaultSort' => false,

    /**
     * The direction of the default sort.
     * Possible values: 'asc' or 'desc'.
     *
     * @var string
     */
    'defaultSortDirection' => "asc",

    /**
     * Determines if the column is hidden by default.
     *
     * @var bool
     */
    'hidden' => false,

    /**
     * The decimal precision for number-based columns.
     * Used in rendering and searching functions.
     *
     * @var int
     */
    'decimalPrecision' => 2,
];

/**
 * Creates and renders a data grid with dynamic columns, filtering, searching, and sorting.
 *
 * This function normalizes column properties, fetches stored configurations,
 * processes search inputs, builds and executes queries, and renders the data grid.
 *
 * @param string $id The unique identifier for the data grid.
 * @param array $grid_data Configuration data for the grid, including columns, filters, and styling.
 *                         'printAll' => true renders every row on one page for a print view, without search or controls.
 * @return array The fetched rows from the database for display.
 */
function create_datagrid($id, $grid_data) {
    global $defaultValues;
    global $bruger_id;
    global $db;

    // A print view ('printAll') lists every row on one page, with no search and no controls. The search, page size,
    // offset and sorting the user keeps for the screen are neither applied nor stored.
    $printAll = !empty($grid_data['printAll']);

    // If clear_grid is requested for this grid, delete the user's datatable entry to reset everything
    if (!$printAll && isset($_GET['clear_grid']) && $_GET['clear_grid'] === $id) {
        db_modify("DELETE FROM datatables WHERE user_id = $bruger_id AND tabel_id='$id'", __FILE__ . " line " . __LINE__);
        // Redirect to the base URL without the clear_grid parameter
        $url = strtok($_SERVER['REQUEST_URI'], '?');
        header("Location: $url");
        exit;
    }


    // Normalize columns with default values
    $columns = normalize_columns($grid_data['columns'], $defaultValues);
    
    $columns_filtered = array_filter($columns, function ($item) {
        return !$item["hidden"];
    });

    // Retrieve filters
    $filters = $grid_data["filters"];
    $searchId1 = if_isset($_GET, NULL, "search");
    $searchId2 = if_isset($searchId1,NULL, $id); //properly handle the if_isset values
    // Fetch stored grid setup from the database
    list($columns_setup, $search_setup, $filter_setup) = fetch_grid_setup(
        $id,
        $columns_filtered,
        $printAll ? array() : if_isset($searchId2, array()),
        $filters
    );
    $stored_column_setup = $columns_setup;
    $columns_setup = decode_grid_json_array($columns_setup, $columns_filtered);
    // SD-685: the code's columns define which columns exist and what they are called;
    // the stored row contributes the user's preferences only (matched on 'field').
    $columns_updated = merge_column_setup($columns_setup, $columns);
    // SD-685 review: a setup saved before the rows carried a 'visible' flag is normalised here,
    // once, where both the stored rows and the code's columns are known. No manual save, and the
    // next load sees a current setup; absent code columns are stored as removed so they stay out.
    if (grid_setup_is_legacy($columns_setup)) {
        save_normalized_column_setup($id, $columns_setup, $columns, $stored_column_setup);
    }

    // Process search input
    $search_setup = decode_grid_json_array($search_setup, array());
    $s3 = if_isset($_GET, NULL,"search"); // prevent excessive error logs
    $s4 = if_isset($s3, NULL, $id);
    $searchTerms = $printAll ? array() : if_isset($s4, $search_setup);
    $search_json  = db_escape_string(json_encode($searchTerms));
    // Log the value of $s3


    // Retrieve stored grid settings from the database
    $q = "SELECT search_setup, rowcount, \"offset\", \"sort\" FROM datatables WHERE user_id = $bruger_id AND tabel_id='$id'";
    $r = db_fetch_array(db_select($q, __FILE__ . " line " . __LINE__));

    // Determine sorting, row count, and offset
    $sortArrayGet = if_isset($_GET, NULL, 'sort');
    $sortArrayDb = if_isset($r,NULL, 'sort');
    $sortId = if_isset($sortArrayGet, NULL, $id);
    # $sort = if_isset($_GET["sort"][$id], if_isset($r["sort"], get_default_sort($columns_updated)));
     if(!$sortId){
       $sort = if_isset($sortArrayDb, get_default_sort($columns_updated)); #This is for database stored values
     }else{
        $sort = $sortId; #This is necessary for handling GET values...don't remove it, else sorting fails for some implemented pages
     }

     $rowC1 = if_isset($_GET, NULL, "rowcount");
     $rowCId = if_isset($rowC1,NULL,$id);
     $rowCdb = if_isset($r, NULL,"rowcount"); //properly use the if_isset to prevent too many error logs
     #$selectedrowcount = if_isset($_GET["rowcount"][$id], if_isset($r["rowcount"], 100));
    $defaultRowCount = if_isset($grid_data, 100, 'defaultRowCount');
    $selectedrowcount = if_isset($rowCId, if_isset($rowCdb, $defaultRowCount));
    if ($printAll) {
        $selectedrowcount = 999999999;
    }
  
    // Check if search has actually changed (not just submitted)
    // Decode stored search for proper comparison
    $stored_search_array = json_decode(if_isset($r, '{}', 'search_setup'), true);
    if (!is_array($stored_search_array)) {
        $stored_search_array = array();
    }
    $current_search_array = isset($_GET["search"][$id]) ? $_GET["search"][$id] : $stored_search_array;
    if (!is_array($current_search_array)) {
        $current_search_array = array();
    }
    
    // Compare arrays - search changed if any value is different
    $search_actually_changed = false;
    if (isset($_GET["search"][$id]) && !$printAll) { // a print view has no search, so it changes nothing (not even the scroll position)
        // Check if any search term is different from stored
        foreach ($current_search_array as $field => $value) {
            $stored_value = isset($stored_search_array[$field]) ? $stored_search_array[$field] : '';
            if ($value != $stored_value) {
                $search_actually_changed = true;
                break;
            }
        }
        // Also check if any stored term was removed
        if (!$search_actually_changed) {
            foreach ($stored_search_array as $field => $value) {
                $current_value = isset($current_search_array[$field]) ? $current_search_array[$field] : '';
                if ($value != $current_value) {
                    $search_actually_changed = true;
                    break;
                }
            }
        }
    }
    
    // Use isset to avoid zero triggering if
    // Reset offset to 0 only when search actually changed, otherwise respect pagination
    if ($search_actually_changed || $printAll) {
        $offset = 0;
    } else {
        $offset = isset($_GET["offset"][$id]) ? $_GET["offset"][$id] : (
                  isset($r["offset"]) ? $r["offset"] : 
                  0
                  );
    }

    // Reset scroll position if search parameters changed
    if ($search_actually_changed) {
        print "
        <script>
            var scrollKey = 'scrollpos-datatable-$id';
            localStorage.setItem(scrollKey, 0);
        </script>";
    }

    // Update search configuration in the database
    if (isset($_GET["search"][$id]) && !$printAll) {
        $qtxt = "UPDATE datatables SET search_setup='".($search_json)."', rowcount=$selectedrowcount, \"offset\"=$offset, \"sort\"='".str_replace("'", "''", $sort)."' WHERE user_id = $bruger_id AND tabel_id='$id'";
        db_modify($qtxt, __FILE__ . " line " . __LINE__);
    }

    // Process filters
    $filters_setup = decode_grid_json_array($filter_setup, array());
    $filters_updated = updateCheckedValues($filters, $filters_setup);

    // Get additional configurations
    $rowStyleFn = if_isset($grid_data, NULL,'rowStyle');
    $metaColumnFn = if_isset($grid_data,NULL,'metaColumn');
    $metaColumnHeaders = if_isset($grid_data, NULL,'metaColumnHeaders');
    $totalWidth = calculate_total_width($columns_updated);
    $menuData = if_isset($_GET, [], 'menu');
    $menu = $printAll ? "main" : if_isset($menuData, "main", $id);// ['main', 'kolonner', 'filtre']; a print view only lists rows

    $rows = array();
    $query = "";
 
    // Handle different menu options
    if ($menu == "main") {
        // Build and execute the main query
        $query = build_query($id, $grid_data, $columns_updated, $filters_updated, $searchTerms, $sort, $selectedrowcount, $offset);
        
        print "<!-- \n DEBUG QUERY \n\n$query -->";
        
        $sqlquery = db_select($query, __FILE__ . " line " . __LINE__);
        $rows = fetch_rows_from_query($sqlquery);

        // Optional preload hook: allows bulk data loading before per-row rendering callbacks fire
        $preloadFn = if_isset($grid_data, NULL, 'preload');
        if ($preloadFn) $preloadFn($rows);

        // Fetch total row count
        $countQuery = build_count_query($grid_data, $columns_updated, $filters_updated, $searchTerms, $sort);
        $countResult = db_select($countQuery, __FILE__ . " line " . __LINE__);
        $totalItems = db_fetch_array($countResult)["total_items"];
        $totalRows = count($rows);
 
        // Render the data grid
        render_datagrid(
            $id,
            $columns_updated, 
            $rows, 
            $totalWidth, 
            $searchTerms, 
            $rowStyleFn, 
            $metaColumnFn,
            $metaColumnHeaders,
            $query, 
            $sort,
            $selectedrowcount,
            $totalItems,
            $totalRows,
            $offset,
            $menu,
            $printAll
        );

        // Render additional styles and scripts
        render_search_style();
        render_dropdown_style();
        if (!$printAll) {
            render_pagination_script($id);
            render_sort_script($id);
        }

    } else if ($menu == "kolonner") {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            // Save column configuration
            save_column_setup($id);
            // Refetch column setup
            list($columns_setup, $search_setup, $filter_setup) = fetch_grid_setup(
                $id,
                $columns_filtered,
                if_isset($_GET["search"][$id], array()),
                $filters
            );
            $columns_setup = decode_grid_json_array($columns_setup, array());
            $filters_setup = decode_grid_json_array($filter_setup, array());
            $filters_updated = updateCheckedValues($filters, $filters_setup);
            // SD-685: the editor has to show what was just saved, so re-merge the
            // refetched setup instead of the one merged before save_column_setup().
            $columns_updated = merge_column_setup($columns_setup, $columns);
        }

        // Render column setup interface
        render_column_setup($id, $columns_updated, $columns, grid_setup_added_since_setup($columns_setup));
        render_column_edit_style();
        render_move_script();

    } else if ($menu == "filtre") {
        if ($_SERVER["REQUEST_METHOD"] == "POST") {
            // Save filter configuration
            save_filter_setup($id);
            // Refetch filter setup
            list($columns_setup, $search_setup, $filter_setup) = fetch_grid_setup(
                $id,
                $columns_filtered,
                if_isset($_GET["search"][$id], array()),
                $filters
            );
            $columns_setup = decode_grid_json_array($columns_setup, array());
            $filters_setup = decode_grid_json_array($filter_setup, array());
            $filters_updated = updateCheckedValues($filters, $filters_setup);
        }

        // Render filter setup interface
        render_filter_setup($id, $filters_updated, $filters);
        render_filter_edit_style();
        render_move_script();
    }
 
    // Render dropdown script for interactions; a print view has none, and must not save its scroll position
    if (!$printAll) {
        render_dropdown_script($id, $query);
    }

    return $rows;
}

function decode_grid_json_array($json, $fallback = array()) {
    if (is_array($json)) return $json;
    if ($json === null || $json === '') return $fallback;

    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : $fallback;
}


/**
 * Fetches or initializes the grid setup for a specific table and user.
 *
 * This function retrieves the column setup, search setup, and filter setup 
 * for a given table ID (`$id`) and user (`$bruger_id`). If no existing 
 * configuration is found, it initializes and saves a new setup based on 
 * the provided parameters.
 *
 * @param string $id The table ID for which the grid setup is fetched.
 * @param array $columns_filtered An array of filtered column configurations.
 * @param array $search_setup An array defining the search setup.
 * @param array $filters An array containing filter configurations.
 * 
 * @global int $bruger_id The current user's ID.
 * 
 * @return array|null Returns an associative array with `column_setup`, 
 *                    `search_setup`, and `filter_setup` if found. 
 *                    Returns `null` if the query fails.
 */
function fetch_grid_setup($id, $columns_filtered, $search_setup, $filters) {
    global $bruger_id;

    // Query to retrieve the existing grid setup for the user and table
    $q = "SELECT column_setup, search_setup, filter_setup 
          FROM datatables 
          WHERE user_id = $bruger_id AND tabel_id='$id'";
    $r = db_fetch_array(db_select($q, __FILE__ . " line " . __LINE__));

    // If no existing setup is found, initialize and save a new one
    if (!$r) {
        // Prepare column setup, retaining only necessary fields
        $columns_save = array_map(
            function ($column) {
                return [
                    'field' => if_isset($column['field'], null),
                    // SD-685 review: a setup written now is current from the start. It carries the
                    // per-row 'visible' flag, so grid_setup_is_legacy() never sees it as a snapshot
                    // and the first load does not normalise (or write) anything for a new user. The
                    // code's own headerName/description are deliberately not stored: they follow the
                    // session language through the code instead of freezing the language this row
                    // happened to be created in. A rename is stored as customHeaderName when the
                    // user sets one.
                    'visible' => true,
                    'width' => if_isset($column['width'], null),
                    'align' => if_isset($column['align'], null),
                ];
            },
            $columns_filtered
        );

        // Encode configurations as JSON for storage
        $columns_json = db_escape_string(json_encode($columns_save));
        // SD-686: a fresh grid row starts with an empty *selection* map. Filter
        // defaults belong to the page's $filters definition and are applied by
        // updateCheckedValues(); storing the definitions here left the declared
        // defaults unreadable on the first page view.
        $filters_json = '{}';
        $search_json  = db_escape_string(json_encode($search_setup));

        // Insert the new grid setup into the database
        db_modify("INSERT INTO datatables (user_id, column_setup, search_setup, filter_setup, tabel_id) 
                   VALUES ($bruger_id, '$columns_json', '$search_json', '$filters_json', '$id')", 
                   __FILE__ . " line " . __LINE__);

        // Re-fetch the newly inserted setup
        $q = "SELECT column_setup, search_setup, filter_setup 
              FROM datatables 
              WHERE user_id = $bruger_id AND tabel_id='$id'";
        $r = db_fetch_array(db_select($q, __FILE__ . " line " . __LINE__));
    }

    return $r;
}


/**
 * SD-685 review: every text the code itself can display for one column, so a
 * stored legacy header can be told apart from a personal rename without knowing
 * which language the row was saved in.
 *
 * A column that declares headerText (the raw "tekst_id|default" its header was
 * resolved from) contributes every stored translation of that tekst_id plus the
 * default after the pipe; a literal header column has exactly one form.
 *
 * @param array $column A code column definition, optionally carrying headerText.
 * @return array<int,string> The texts the code can produce for this column.
 */
function grid_known_header_texts($column) {
    static $cache = array();

    $known = array($column['headerName']);
    // Callers that already hold the texts (and tests) can pass the set straight in.
    if (isset($column['headerTexts']) && is_array($column['headerTexts'])) {
        return array_values(array_unique(array_merge($known, $column['headerTexts'])));
    }
    if (empty($column['headerText'])) return $known;

    $parts = explode('|', $column['headerText'], 2);
    if (isset($parts[1]) && $parts[1] !== '') $known[] = $parts[1];
    if (!preg_match('/^[0-9]+$/', $parts[0])) return array_values(array_unique($known));

    $tekstId = (int) $parts[0];
    if (!isset($cache[$tekstId])) {
        $texts = array();
        if (function_exists('db_select') && function_exists('db_fetch_array')) {
            $q = db_select("select tekst from tekster where tekst_id = '$tekstId'", __FILE__ . " line " . __LINE__);
            while ($r = db_fetch_array($q)) {
                if (isset($r['tekst']) && $r['tekst'] !== '') $texts[] = $r['tekst'];
            }
        }
        $cache[$tekstId] = $texts;
    }

    return array_values(array_unique(array_merge($known, $cache[$tekstId])));
}
/**
 * Escapes a column-configuration value for HTML text or a single-quoted attribute.
 *
 * headerName and description are free text a user types in the kolonner editor, and
 * save_column_setup() persists them per user in datatables.column_setup. They are echoed again on
 * every later render of that grid, so an unescaped value is stored XSS, not merely reflected -
 * and because this codebase carries no CSRF tokens, the save can be triggered on another logged-in
 * user's behalf, which makes it attacker-reachable rather than self-inflicted.
 *
 * ENT_QUOTES because every attribute grid.php writes is single-quoted.
 *
 * For displayed text only: it decodes entities first (SST-990). A value an input posts back goes
 * through grid_html_exact() instead.
 *
 * @param mixed $value The stored value.
 * @return string Safe for HTML text and for a single- or double-quoted attribute.
 */
function grid_html($value) {
    return htmlspecialchars(grid_plain_text($value), ENT_QUOTES, 'UTF-8');
}

/**
 * SST-990 review: escapes a value an input posts back, without decoding its entities first.
 *
 * The kolonner editor's header and description inputs are posted back and stored by
 * save_column_setup(). grid_html() would decode them, so every unchanged save would strip one level
 * of entities from the user's own text ("A &amp;amp; B" becomes "A &amp; B", then "A & B"). Escaping
 * the stored text as-is makes the browser post back exactly what was saved.
 *
 * @param mixed $value The stored value.
 * @return string Safe for HTML text and for a single- or double-quoted attribute.
 */
function grid_html_exact($value) {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/**
 * SST-990: decodes the HTML entities in a column header or description to plain text.
 *
 * Older regnskaber still hold texts such as "Bem&aelig;rkning" in the tekster table, and findtekst()
 * returns them as stored. grid_html() escapes every header, so without this step the entity itself is
 * shown. Decoding first is safe because grid_html() escapes the result again: "&lt;script&gt;" ends
 * up as escaped text, never as a tag.
 *
 * @param mixed $value A header or description, possibly holding HTML entities.
 * @return string The same text with the entities decoded.
 */
function grid_plain_text($value) {
    return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Reduces a stored column alignment to one of the three values the editor offers.
 *
 * align reaches the grid inside style='text-align: ...'. The editor renders it as a <select> of
 * left/center/right, but nothing validates what is actually posted, and merge_column_setup() copies
 * the stored value onto the column as-is. Escaping alone would still let a stored value inject
 * further CSS declarations, so it is whitelisted instead: anything unrecognised falls back to left.
 *
 * @param mixed $align The stored alignment.
 * @return string 'left', 'center' or 'right'.
 */
function grid_align($align) {
    $align = strtolower(trim((string) $align));
    return in_array($align, array('left', 'center', 'right'), true) ? $align : 'left';
}

/**
 * SD-685 review: does this stored setup predate the per-row 'visible' flag?
 *
 * The column editor used to record a removal by dropping the row, so in a setup without the
 * flag an absent code column was removed by the user rather than added to the code since.
 * merge_column_setup() keeps those columns out; the first save writes the flags, after which
 * code columns added later surface again.
 *
 * @param array $setup The column setup stored in datatables.column_setup (decoded).
 * @return bool True when the setup has rows and none of them carries a 'visible' flag.
 */
function grid_setup_is_legacy(array $setup) {
    if (empty($setup)) return false;
    foreach ($setup as $row) {
        if (is_array($row) && array_key_exists('visible', $row)) return false;
    }
    return true;
}

/**
 * SD-685 review: the rows the normalisation invented for a legacy setup - the code has the
 * column, the setup did not. They stay hidden, but the column editor lists them so the absence
 * is visible and a position brings the column back. A column the user removed on purpose is not
 * in this list: its absence was their own choice.
 *
 * @param array $setup The column setup stored in datatables.column_setup (decoded).
 * @return array The rows added by the normalisation, in stored order.
 */
function grid_setup_added_since_setup(array $setup) {
    $rows = array();
    foreach ($setup as $row) {
        if (is_array($row) && !empty($row['addedSinceSetup']) && empty($row['visible'])) {
            $rows[] = $row;
        }
    }
    return $rows;
}

/**
 * SD-685 review: the rows to store for a setup saved before the 'visible' flag existed.
 *
 * The user's own rows are kept exactly as they are and marked visible; every code column they do
 * not have is recorded as removed, because an absent row is what the old editor left behind when
 * the user deleted the column. Stored once, so merge_column_setup() no longer has to guess and
 * code columns added after this point still reach the user.
 *
 * @param array $setup The column setup stored in datatables.column_setup (decoded).
 * @param array $codeColumns All code-defined columns, including code-hidden ones.
 * @return array The rows to store.
 */
function normalize_legacy_column_setup(array $setup, array $codeColumns) {
    $known = array();
    $rows = array();
    foreach ($setup as $row) {
        if (!is_array($row) || empty($row['field'])) continue;
        if (!array_key_exists('visible', $row)) $row['visible'] = true;
        $rows[] = $row;
        $known[$row['field']] = true;
    }
    foreach ($codeColumns as $column) {
        $field = isset($column['field']) ? $column['field'] : null;
        if ($field === null || isset($known[$field]) || !empty($column['hidden'])) continue;
        $rows[] = array(
            'field'   => $field,
            'visible' => false,
            // Provenance: the code has this column, the setup did not - which is not the same as
            // the user having removed it. Recorded so the guess stays reversible instead of being
            // turned into a preference, and so a column editor can present the column as hidden
            // rather than leaving its absence invisible.
            'addedSinceSetup' => true,
            'width'   => isset($column['width']) ? $column['width'] : 1,
            'align'   => isset($column['align']) ? $column['align'] : 'left',
        );
        $known[$field] = true;
    }
    return $rows;
}

/**
 * SD-685 review: store those rows once, so the guess merge_column_setup() makes for a legacy setup
 * is over and only the user's own rows are left to interpret.
 *
 * @param string $id The grid id (datatables.tabel_id).
 * @param array $setup The column setup stored in datatables.column_setup (decoded).
 * @param array $codeColumns All code-defined columns, including code-hidden ones.
 * @param string|null $stored The stored value this setup was decoded from, for the compare-and-set.
 * @return void
 */
function save_normalized_column_setup($id, array $setup, array $codeColumns, $stored = null) {
    global $bruger_id;
    $user_id = (int)$bruger_id;
    if (!$user_id) return;
    $tabel_id = db_escape_string($id);
    $json = db_escape_string(json_encode(normalize_legacy_column_setup($setup, $codeColumns)));
    $qtxt = "UPDATE datatables SET column_setup = '$json' WHERE user_id = $user_id AND tabel_id = '$tabel_id'";
    // Only replace the row we actually read: a save from another tab between the read and this
    // write must win, and the setup stays legacy for the next load to normalise instead.
    if ($stored !== null) $qtxt .= " AND column_setup = '" . db_escape_string($stored) . "'";
    db_modify($qtxt, __FILE__ . " line " . __LINE__);
}

/**
 * SD-685: merges the code's column definitions with the user's stored column setup.
 *
 * The code defines which columns exist and what they are called, so a translated
 * headerName/description or a newly added column reaches every user. The stored row
 * only contributes the user's preferences, matched on the language-independent
 * 'field': row order, width, align, visibility, and the optional user texts
 * ("Valgfri overskrift"/"Valgfri beskrivelse") which override the code's text when set.
 *
 * @param array $setup The column setup stored in datatables.column_setup (decoded).
 * @param array $codeColumns All code-defined columns, including code-hidden ones.
 * @return array The columns to render, in the user's order.
 */
function merge_column_setup(array $setup, array $codeColumns, $honourRemovedColumns = true) {
    $prefs = array();
    $order = array();
    foreach (array_values($setup) as $index => $row) {
        if (empty($row['field']) || isset($prefs[$row['field']])) {
            continue;
        }
        $prefs[$row['field']] = $row;
        $order[$row['field']] = $index;
    }

    // SD-685 review: see grid_setup_is_legacy() - in a setup saved before the flags existed an
    // absent code column was removed by the user, so it stays out until the setup is saved once.
    $legacySetup = grid_setup_is_legacy($setup);

    $merged = array();
    foreach (array_values($codeColumns) as $index => $column) {
        $field = isset($column['field']) ? $column['field'] : null;
        $saved = isset($prefs[$field]) ? $prefs[$field] : array();
        $surfaced = isset($prefs[$field]);

        // A code-hidden column stays out unless this user has it in their setup.
        if (!empty($column['hidden']) && !$surfaced) {
            continue;
        }
        // A stored column the user removed stays hidden.
        if (isset($saved['visible']) && $saved['visible'] === false) {
            continue;
        }
        if ($honourRemovedColumns && $legacySetup && !$surfaced) {
            continue;
        }

        // SD-685 review: rows saved before customHeaderName stored the code's own text
        // (the editor pre-filled it), so a legacy headerName is only kept as a personal
        // rename when the code could not have produced it in any language.
        $customHeaderName = isset($saved['customHeaderName']) ? $saved['customHeaderName'] : '';
        // Kept unless the code provably produces it: dropping a value the code cannot
        // produce would destroy a rename saved before customHeaderName existed.
        // SST-990: compared in decoded form, so a legacy "Bem&aelig;rkning" still counts as the
        // code's "Bemærkning" once the tekster row is corrected.
        if ($customHeaderName === '' && isset($saved['headerName']) && $saved['headerName'] !== ''
                && !in_array(grid_plain_text($saved['headerName']),
                    array_map('grid_plain_text', grid_known_header_texts($column)), true)) {
            $customHeaderName = $saved['headerName'];
        }
        $column['customHeaderName']  = $customHeaderName;
        $column['customDescription'] = isset($saved['customDescription']) ? $saved['customDescription'] : '';
        if ($column['customHeaderName'] !== '') {
            $column['headerName'] = $column['customHeaderName'];
        }
        if ($column['customDescription'] !== '') {
            $column['description'] = $column['customDescription'];
        }
        foreach (array('width', 'align') as $pref) {
            if (isset($saved[$pref]) && $saved[$pref] !== '') {
                $column[$pref] = $saved[$pref];
            }
        }
        if ($surfaced) {
            $column['hidden'] = false;
        }

        $column['_order'] = $surfaced ? $order[$field] : PHP_INT_MAX;
        $column['_code']  = $index;
        $merged[] = $column;
    }

    usort($merged, function ($a, $b) {
        if ($a['_order'] === $b['_order']) {
            return $a['_code'] - $b['_code'];
        }
        return ($a['_order'] < $b['_order']) ? -1 : 1;
    });
    foreach ($merged as &$column) {
        unset($column['_order'], $column['_code']);
    }
    unset($column);

    return $merged;
}

/**
 * Updates the 'checked' values for options in the first array based on the second array.
 *
 * This function loops through the filters in the first array and updates the 'checked' state of each option
 * based on the values found in the second array, where the key corresponds to the filter's name.
 *
 * @param array $firstArray The first array containing filters with options to be updated.
 * @param array $secondArray The second array providing the updates for each filter.
 * @return array The updated first array with the 'checked' values for options updated.
 */
function updateCheckedValues(array $firstArray, array $secondArray) {
    // SD-686: only a saved *selection* map may override a filter option's declared
    // default. Where nothing (or only a legacy definition list) has been saved, the
    // declared value stays in force instead of being forced back to ''.
    // SD-685: a filter group/option may declare a language-independent
    // filterKey/optionKey. The stored selection is looked up by that key, with the
    // display text as fallback so rows saved before keys existed keep working.
    foreach ($firstArray as &$filter) {
        $groupKeys = array(isset($filter['filterKey']) ? $filter['filterKey'] : $filter['filterName'], $filter['filterName']);
        $updatesForFilter = array();
        foreach ($groupKeys as $groupKey) {
            if (isset($secondArray[$groupKey]) && is_array($secondArray[$groupKey])) {
                $updatesForFilter = $secondArray[$groupKey];
                break;
            }
        }
        foreach ($filter['options'] as &$option) {
            if (!isset($option['checked'])) {
                $option['checked'] = '';
            }
            $optionKeys = array(isset($option['optionKey']) ? $option['optionKey'] : $option['name'], $option['name']);
            foreach ($optionKeys as $optionKey) {
                if (isset($updatesForFilter[$optionKey])) {
                    $option['checked'] = $updatesForFilter[$optionKey];
                    break;
                }
            }
        }
    }
    return $firstArray;
}

/**
 * Normalizes an array of columns by ensuring that all columns have values for all specified keys.
 *
 * This function checks if each column in the array contains all the keys from the default values array.
 * If a column is missing a key, it assigns the corresponding default value.
 *
 * @param array $columns The array of columns to be normalized.
 * @param array $defaultValues The default values to be used for missing keys in each column.
 * @return array The normalized array of columns with default values for missing keys.
 */
function normalize_columns($columns, $defaultValues) {
    $normalizedColumns = [];
    foreach ($columns as $column) {
        foreach ($defaultValues as $key => $defaultValue) {
            if (!isset($column[$key])) {
                $column[$key] = $defaultValue;
            }
        }
        $normalizedColumns[] = $column;
    }
    return $normalizedColumns;
}


/**
 * Gets the default sort key from the columns array.
 * If no default sort key is set, the first sortable column is returned.
 *
 * @param array $columns An array of column definitions, each containing a field, sortable status, and default sort direction.
 * @return string|null The default sort key in the format "field direction", or null if no sortable column is found.
 */
function get_default_sort($columns) {
    $default = null;

    foreach ($columns as $column) {
        if ($column['sortable'] && ($default == null || $column['defaultSort'])) {
            $default = $column['field'] ." ". $column["defaultSortDirection"];
        }
    }

    return $default;
}

/**
 * Builds a query string based on filters, search terms, sorting, pagination, and other parameters.
 *
 * @param string $id The ID used to reference the query.
 * @param array $grid_data An array containing the base query and other data for constructing the query.
 * @param array $columns An array of column definitions used for sorting, searching, and filtering.
 * @param array $filters An array of filter definitions.
 * @param array $searchTerms (optional) An associative array of search terms where the key is the column field name and the value is the search term.
 * @param string $sort The sorting condition (e.g., "field ASC" or "field DESC").
 * @param int $rowCount The number of rows to return.
 * @param int $offset The starting point for the result set (used for pagination).
 * @return string The final SQL query with all conditions applied.
 */
function build_query($id, $grid_data, $columns, $filters, $searchTerms = [], $sort, $rowCount, $offset) {
    $query = $grid_data['query'];

    $filterstring = "";
    $i=0;
    foreach ($filters as $filter) {
        $i++;
        $tmp = "(";
        foreach ($filter["options"] as $filterItem) {
            $sqlOn = isset($filterItem["sqlOn"]) ? $filterItem["sqlOn"] : "";
            $sqlOff = isset($filterItem["sqlOff"]) ? $filterItem["sqlOff"] : "";
            $joinOp = isset($filter['joinOperator']) ? $filter['joinOperator'] : "";
            
            if ($filterItem["checked"] == "checked" && $sqlOn != "") {
                $tmp .= $sqlOn;
                $tmp .= " " . $joinOp . " ";
            }
            if ($filterItem["checked"] == "" && $sqlOff != "") {
                $tmp .= $sqlOff;
                $tmp .= " " . $joinOp . " ";
            }
        }
        $joinOp = isset($filter['joinOperator']) ? $filter['joinOperator'] : "";
        $tmp = rtrim($tmp, " " . $joinOp . " ");
        $tmp .= ")";
        if ($tmp != "()") {
            $filterstring .= $tmp;
            $filterstring .= " AND ";
        }
    }
    $filterstring = rtrim($filterstring, " AND ");
    if ($filterstring == "") {
        $filterstring = "1=1";
    }

    // Add search condition if searchTerm is provided
    if (!empty($searchTerms)) {
        // Filter columns that are searchable
        $searchableColumns = array_filter($columns, function ($col) {
            return if_isset($col['searchable'], false);
        });
        

        // Build the search condition
        $searchConditions = [];
        foreach ($searchableColumns as $column) {
            if (!empty($searchTerms[$column['field']]) || (isset($searchTerms[$column['field']]) && $searchTerms[$column['field']] == '0')) {
                $term = addslashes($searchTerms[$column['field']]);
                // Convert both the column value and the search term to lowercase
                if ($term !== '') {
                    $searchConditions[] = $column['generateSearch']($column, $term);
                }
            }
        }

        // Combine search conditions
        $search = !empty($searchConditions) ? "(" . implode(" AND ", $searchConditions) . ")" : "1=1";
        $query = str_replace("{{WHERE}}", $filterstring." AND ".$search, $query);
    } else {
        // Default WHERE clause if no search term
        $query = str_replace("{{WHERE}}", $filterstring == "" ? "1=1" : $filterstring, $query);
    }

    # Is always set due to get_default_sort
    $sort = apply_sort_sqlOverride($sort, $columns);
    $query = str_replace("{{SORT}}", $sort, $query);

    $query .= " LIMIT $rowCount OFFSET $offset"; // Add limit for performance

    return $query;
}

/**
 * Builds the ORDER BY expression from the request-sourced sort value.
 * Replaces the bare sort field with its sqlOverride when defined, so ORDER BY is unambiguous.
 * The field must match a configured column or a plain identifier and the direction is
 * normalized to asc/desc before either is placed into the query.
 * Descending sorts append NULLS LAST because Postgres defaults DESC to NULLS FIRST,
 * which would let rows without a value displace the newest rows at the top.
 *
 * @param string $sort The sort value, e.g. "field" or "field desc".
 * @param array $columns The grid's column definitions.
 * @return string The validated ORDER BY expression.
 */
function apply_sort_sqlOverride($sort, $columns) {
    if (!is_string($sort) || trim($sort) === '' || !is_array($columns)) return '1';
    $parts = preg_split('/\s+/', trim($sort), 2);
    $field = $parts[0];
    $dir   = isset($parts[1]) ? strtolower(trim($parts[1])) : '';
    if ($dir != 'asc' && $dir != 'desc') {
        $dir = '';
    }
    $sortColumn = null;
    if (isset($columns[$field]) && is_array($columns[$field])
        && isset($columns[$field]['field']) && $columns[$field]['field'] === $field) {
        $sortColumn = $columns[$field];
    } else {
        foreach ($columns as $col) {
            if (is_array($col) && isset($col['field']) && $col['field'] === $field) {
                $sortColumn = $col;
                break;
            }
        }
    }
    if (!$sortColumn || (isset($sortColumn['sortable']) && !$sortColumn['sortable'])) {
        return '1';
    }
    if ($sortColumn && !empty($sortColumn['sqlOverride'])) {
        $field = $sortColumn['sqlOverride'];
    }
    $orderBy = trim($field . ' ' . $dir);
    if ($dir == 'desc') {
        $orderBy .= ' NULLS LAST';
    }
    return $orderBy;
}


/**
 * Builds a count query to count the total number of rows based on filters, search terms, and other parameters.
 *
 * @param array $grid_data An array containing the base query and other data for constructing the query.
 * @param array $columns An array of column definitions used for sorting, searching, and filtering.
 * @param array $filters An array of filter definitions.
 * @param array $searchTerms (optional) An associative array of search terms where the key is the column field name and the value is the search term.
 * @param string $sort The sorting condition (although not needed for counting, it's included for consistency).
 * @return string The final count query to return the total number of rows.
 */
function build_count_query($grid_data, $columns, $filters, $searchTerms = [], $sort) {
    // Start with the original query and modify it for counting rows
    $query = $grid_data['query'];

    $filterstring = "";
    $i=0;
    foreach ($filters as $filter) {
        $i++;
        $tmp = "(";
        foreach ($filter["options"] as $filterItem) {
            $sqlOn = isset($filterItem["sqlOn"]) ? $filterItem["sqlOn"] : "";
            $sqlOff = isset($filterItem["sqlOff"]) ? $filterItem["sqlOff"] : "";
            $joinOp = isset($filter['joinOperator']) ? $filter['joinOperator'] : "";
            
            if ($filterItem["checked"] == "checked" && $sqlOn != "") {
                $tmp .= $sqlOn;
                $tmp .= " " . $joinOp . " ";
            }
            if ($filterItem["checked"] == "" && $sqlOff != "") {
                $tmp .= $sqlOff;
                $tmp .= " " . $joinOp . " ";
            }
        }
        $joinOp = isset($filter['joinOperator']) ? $filter['joinOperator'] : "";
        $tmp = rtrim($tmp, " " . $joinOp . " ");
        $tmp .= ")";
        if ($tmp != "()") {
            $filterstring .= $tmp;
            $filterstring .= " AND ";
        }
    }
    $filterstring = rtrim($filterstring, " AND ");
    if ($filterstring == "") {
        $filterstring = "1=1";
    }

    // Add search condition if searchTerm is provided
    if (!empty($searchTerms)) {
        // Filter columns that are searchable
        $searchableColumns = array_filter($columns, function ($col) {
            return if_isset($col['searchable'], false);
        });
        
        // Build the search condition
        $searchConditions = [];
        foreach ($searchableColumns as $column) {
            if (!empty($searchTerms[$column['field']]) || (isset($searchTerms[$column['field']]) && $searchTerms[$column['field']] == '0')) {
                $term = addslashes($searchTerms[$column['field']]);
                if ($term !== '') {
                    $searchConditions[] = $column['generateSearch']($column, $term);
                }
            }
        }

        // Combine search conditions
        $search = !empty($searchConditions) ? "(" . implode(" AND ", $searchConditions) . ")" : "1=1";
        $query = str_replace("{{WHERE}}", $filterstring." AND ".$search, $query);
    } else {
        // Default WHERE clause if no search term
        $query = str_replace("{{WHERE}}", $filterstring == "" ? "1=1" : $filterstring, $query);
    }

    $sort = apply_sort_sqlOverride($sort, $columns);
    $query = str_replace("{{SORT}}", $sort, $query);

    // Remove the LIMIT clause to count all rows
    $query = preg_replace('/LIMIT \d+/', '', $query);  // Remove LIMIT

    // Add a COUNT wrapper to the query to count the number of rows in the subquery
    $query = "SELECT COUNT(*) as total_items FROM ($query) as subquery";

    return $query;
}


/**
 * Fetches all rows from the provided query and returns them as an array.
 *
 * This function executes a database query and retrieves the result rows one by one,
 * storing each row in an array. Once all rows are fetched, the array is returned.
 *
 * @param string $query The SQL query to execute.
 * 
 * @return array An array of rows fetched from the query result. Each row is an associative array representing a record.
 */
function fetch_rows_from_query($query) {
    $rows = [];
    while ($row = db_fetch_array($query)) {
        $rows[] = $row;
    }
    return $rows;
}

/**
 * Calculates the total width of a set of columns.
 *
 * This function sums up the 'width' property from each column in the provided array
 * and returns the total width. If the total width is zero, the function returns 1
 * to avoid division by zero in further calculations.
 *
 * @param array $columns An array of column data where each element is an associative array
 *                       containing a 'width' key representing the column's width.
 * 
 * @return int The total width of the columns. If the sum of widths is zero, 1 is returned.
 */
function calculate_total_width($columns) {
    $totalWidth = array_sum(array_column_php5($columns, 'width'));
    return $totalWidth == 0 ? 1 : $totalWidth; // Avoid division by zero
}


/**
 * Renders an HTML datagrid table with pagination, search, and dynamic content.
 *
 * This function generates the full HTML structure for a data table, including the table headers,
 * rows, footer, and necessary form fields for sorting, menu selection, and search functionality. 
 * It utilizes helper functions to render specific parts of the table like headers, rows, and footer.
 * The function also supports dynamic styling for rows and additional metadata columns via callback functions.
 *
 * @param string $id The unique identifier for the table. Used to generate dynamic IDs for the table and form elements.
 * @param array $columns An array of column definitions. Each column typically includes properties such as label and key.
 * @param array $rows An array of data rows to be displayed in the table. Each row is an associative array of column key-value pairs.
 * @param int $totalWidth The total width for the table, typically representing the sum of column widths.
 * @param array $searchTerms An array of search terms used to filter table data. Each term corresponds to a column.
 * @param callable|null $rowStyleFn A callback function to define dynamic styles for each row. Receives a row and returns a style string.
 * @param callable|null $metaColumnFn A callback function to render metadata for each row. Receives a row and returns an HTML string.
 * @param array|null $metaColumnHeaders An array of header names for meta columns (e.g., ['Aktiv', 'Inviter']).
 * @param array $query The query parameters used for filtering and sorting the table data. Typically includes search, sort, and pagination data.
 * @param string $sort The current sorting criteria, e.g., the column and direction (e.g., 'column_name ASC').
 * @param int $selectedrowcount The total number of rows selected by the user for some action (e.g., bulk action).
 * @param int $totalItems The total number of items in the data set, used for pagination.
 * @param int $rowCount The number of rows to display per page.
 * @param int $offset The current page offset, which determines which set of rows to display.
 * @param string $menu The current menu option selected in the data grid, used to handle different menu actions.
 * @param bool $printAll Render for a print view with render_print_datagrid() instead.
 *
 * @return void Outputs the full HTML structure of the datagrid, including a table and necessary form fields for interaction.
 */
function render_datagrid($id, $columns, $rows, $totalWidth, $searchTerms, $rowStyleFn, $metaColumnFn, $metaColumnHeaders, $query, $sort, $selectedrowcount, $totalItems, $rowCount, $offset, $menu, $printAll = false) {
    if ($printAll) {
        render_print_datagrid($id, $columns, $rows, $totalWidth, $rowStyleFn, $metaColumnFn, $metaColumnHeaders);
        return;
    }
    // Start table wrapper and form
    // $sort and $menu are read from $_GET['sort'][$id] / $_GET['menu'][$id] and go straight into
    // single-quoted attributes below; a heredoc cannot call functions, so escape them here.
    $sortAttr = htmlspecialchars((string) $sort, ENT_QUOTES, 'UTF-8');
    $menuAttr = htmlspecialchars((string) $menu, ENT_QUOTES, 'UTF-8');
    echo <<<HTML
    <div class="datatable-wrapper" id="datatable-wrapper-$id">
        <form method="GET" action="">
            <input type="hidden" name='sort[{$id}]', value='$sortAttr'>
            <input type="hidden" name='menu[{$id}]', value='$menuAttr'>
            <div class="datatable-search-wrapper">
                <table class="datatable" id="datatable-$id" style="width: 100%;">
                    <thead>
HTML;

    // Render table headers
    render_table_headers($columns, $searchTerms, $totalWidth, $id, $metaColumnHeaders);

    echo <<<HTML
                </thead>
                <tbody>
HTML;

    // Render table rows
    foreach ($rows as $row) {
        $rowStyle = $rowStyleFn ? $rowStyleFn($row) : '';
        $metaColumn = $metaColumnFn ? $metaColumnFn($row) : '';
        echo "<tr style='{$rowStyle}'>";
        render_table_row($columns, $row, $searchTerms);
        echo "$metaColumn</tr>";
    }

    // ==========================================================================
    // OLD FILLER ROWS CODE - Commented out 2025-11-25
    // Problem: Only worked for selectedrowcount < 1000 and filler rows had only 1 <td>
    // ==========================================================================
    // if ($selectedrowcount < 1000) {
    //     for ($i=0; $i < $selectedrowcount - $rowCount; $i++) {
    //         echo "<tr style='background-color: unset; pointer-events: none;' class='filler-row'>";
    //         echo "<td>-&nbsp;</td>";
    //         echo "</tr>";
    //     }
    // }
    // ==========================================================================
    // NEW FILLER ROW CODE - Added 2025-11-25
    // Single filler row that expands to fill remaining vertical space
    // This pushes the footer to the bottom of the container
    // ==========================================================================
    $columnCount = count($columns) + 1; // +1 for the extra dropdown column in header
    echo "<tr class='filler-row'>";
    echo "<td colspan='$columnCount'></td>";
    echo "</tr>";

    echo <<<HTML
                </tbody>
                <tfoot>
HTML;

    // Render table footer
    render_table_footer($id, $selectedrowcount, $totalItems, $rowCount, $offset);

    echo <<<HTML
                </tfoot>
            </table>
        </form>
    </div>
HTML;
}

/**
 * Renders a grid for a print view: the header and every row, without a form, search row, sorting or pager,
 * so nothing in the printed page can submit and change the user's saved grid settings.
 *
 * @param string $id The unique identifier for the table.
 * @param array $columns The columns to render.
 * @param array $rows The rows to render.
 * @param int|float $totalWidth The sum of the column widths.
 * @param callable|null $rowStyleFn Returns a style string for a row.
 * @param callable|null $metaColumnFn Returns extra cells for a row.
 * @param array|null $metaColumnHeaders Header texts of the extra cells.
 * @return void Outputs the table.
 */
function render_print_datagrid($id, $columns, $rows, $totalWidth, $rowStyleFn, $metaColumnFn, $metaColumnHeaders) {
    foreach ($columns as $key => $column) {
        $columns[$key]['sortable'] = false;
    }
    echo "<div class=\"datatable-wrapper\" id=\"datatable-wrapper-$id\">";
    echo "<table class=\"datatable\" id=\"datatable-$id\" style=\"width: 100%;\"><thead>";
    render_table_headers($columns, array(), $totalWidth, $id, $metaColumnHeaders, true);
    echo "</thead><tbody>";
    foreach ($rows as $row) {
        $rowStyle = $rowStyleFn ? $rowStyleFn($row) : '';
        $metaColumn = $metaColumnFn ? $metaColumnFn($row) : '';
        echo "<tr style='{$rowStyle}'>";
        render_table_row($columns, $row, array());
        echo "$metaColumn</tr>";
    }
    echo "</tbody></table></div>";
}

/**
 * Renders the header row and search row for a datagrid table.
 *
 * This function generates the table header with dynamic columns, sortable headers, and optional 
 * descriptions for each column. It also renders the search input fields below each column if 
 * they are defined as searchable. The function supports custom sorting by clicking on column headers 
 * and includes a dropdown menu with additional actions like export and filter options.
 *
 * @param array $columns An array of column definitions. Each column typically includes properties such as:
 *                       - 'field': The field name for the column.
 *                       - 'headerName': The display name of the column.
 *                       - 'width': The width of the column.
 *                       - 'sortable': A boolean indicating if the column is sortable.
 *                       - 'searchable': A boolean indicating if the column is searchable.
 *                       - 'align': The text alignment for the column.
 *                       - 'description': An optional description for the column.
 *                       - 'sqlOverride': Optional SQL override for sorting.
 * @param array $searchTerms An array of search terms used for filtering each column. The keys should match the column field names.
 * @param int $totalWidth The total width of the table, used to calculate the width percentage of each column.
 * @param string $id The unique identifier for the table. Used to generate dynamic IDs and actions related to sorting and interactions.
 *
 * @param array|null $metaColumnHeaders An array of header names for meta columns.
 * @param bool $headerOnly Stop after the header row: no search row and no action menu (print view).
 * @return void Outputs the full HTML structure for the table header and the search row, including sorting functionality and search inputs.
 */
function render_table_headers($columns, $searchTerms, $totalWidth, $id, $metaColumnHeaders = null, $headerOnly = false) {
    print "<tr>";
    foreach ($columns as $column) {
        $width = ($column['width'] / $totalWidth) * 100;
        // The header and description a user typed in the kolonner editor are stored per user in
        // datatables.column_setup and echoed back on every later view of the grid, so an unescaped
        // value is stored XSS rather than a reflected one. align is a <select> in that editor but
        // nothing validates what arrives, and it lands inside a style attribute.
        $headerSafe = grid_html($column['headerName']);
        $alignSafe  = grid_align($column['align']);
        if ($column["sortable"]) {
            $sort_dir = (isset($column['defaultSortDirection']) && $column['defaultSortDirection'] == 'desc') ? 'desc' : 'asc';
            echo "<th
                class='$column[field] sortable-td'
                style='cursor: pointer; text-align: {$alignSafe}; width: {$width}%;'
                onclick=\"setSort$id('$column[field]', '$sort_dir')\"
            >";
            echo "<span class='sortable'>$headerSafe</span>";
        } else {
            echo "<th class='$column[field]' style='text-align: {$alignSafe}; width: {$width}%;'>";
            echo "<span>$headerSafe</span>";
        }
        if ($column["description"]) {
            echo "<br><span style='font-weight: normal;'>" . grid_html($column['description']) . "</span>";
        }
        echo "</th>";
    }
    // Add meta column headers if provided
    if ($metaColumnHeaders && is_array($metaColumnHeaders)) {
        foreach ($metaColumnHeaders as $header) {
            echo "<th style='text-align: center;'>$header</th>";
        }
    }
    print "<th class='filler-row'></th>";
    print "</tr>";
    if ($headerOnly) {
        return; // a print view has no search row and no action menu
    }
    $bgColorSafe = isset($bgColor) ? $bgColor : '';
    print "<tr style='background-color: $bgColorSafe !important;'>";
    foreach ($columns as $column) {
        echo "<th class='$column[field]'>";
        if ($column["searchable"]) {
            $columnSearchTerm = isset($searchTerms[$column['field']]) ? $searchTerms[$column['field']] : '';
            // The search term comes straight from $_GET['search'][$id][field] and is also persisted
            // to datatables.search_setup, so an unescaped value is reflected AND stored. Escaped
            // with ENT_QUOTES because the attribute is single-quoted.
            $searchAttr = htmlspecialchars((string) $columnSearchTerm, ENT_QUOTES, 'UTF-8');
            echo "<input class='inputbox' style='text-align: " . grid_align($column['align']) . "' type='text' name='search[$id][{$column['field']}]' value='$searchAttr' placeholder=''>";
        }
        echo "</th>";
    }
    // Add empty search cells for meta columns
    if ($metaColumnHeaders && is_array($metaColumnHeaders)) {
        foreach ($metaColumnHeaders as $header) {
            echo "<th></th>";
        }
    }

    global $sprog_id;
    $txt1 = findtekst('913|Søg', $sprog_id);
    $txt2 = findtekst('2755|Ryd søgning', $sprog_id);
    $txt3 = findtekst('2756|Eksportér til CSV', $sprog_id);
    $txt4 = findtekst('2757|Eksportér til PDF', $sprog_id);
    $txt5 = findtekst('2148|Redigér', $sprog_id);
    $txt6 = findtekst('2758|Kolonner', $sprog_id);
    $txt7 = findtekst('2759|Filtre', $sprog_id);
    $txt8 = findtekst('2760|Vis SQL', $sprog_id);

    echo <<<HTML
                        <th>
                            <div class="dropdown">
                                <button type="button" class="dropdown-trigger" aria-haspopup="true" aria-label="Handlinger">
                                    <svg id="turn-arrow" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="34px" fill="#000000"><path d="M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z"/></svg>
                                </button>
                                <div class="dropdown-content">
                                    <button type="submit" class="dropdown-btn" onclick="document.getElementsByName('offset[$id]')[0].value='0';">
                                        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M784-120 532-372q-30 24-69 38t-83 14q-109 0-184.5-75.5T120-580q0-109 75.5-184.5T380-840q109 0 184.5 75.5T640-580q0 44-14 83t-38 69l252 252-56 56ZM380-400q75 0 127.5-52.5T560-580q0-75-52.5-127.5T380-760q-75 0-127.5 52.5T200-580q0 75 52.5 127.5T380-400Z"/></svg>
                                        {$txt1}
                                    </button>
                                    <button type="button" onclick="handleAction{$id}('clear')">
                                        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M280-120q-33 0-56.5-23.5T200-200v-520h-40v-80h200v-40h240v40h200v80h-40v520q0 33-23.5 56.5T680-120H280Zm400-600H280v520h400v-520ZM360-280h80v-360h-80v360Zm160 0h80v-360h-80v360ZM280-720v520-520Z"/></svg>
                                        {$txt2}
                                    </button>
                                    <button type="button" onclick="handleAction{$id}('exportCSV')">
                                        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M200-120q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h560q33 0 56.5 23.5T840-760v560q0 33-23.5 56.5T760-120H200Zm240-240H200v160h240v-160Zm80 0v160h240v-160H520Zm-80-80v-160H200v160h240Zm80 0h240v-160H520v160ZM200-680h560v-80H200v80Z"/></svg>
                                        {$txt3}
                                    </button>
                                    <button type="button" onclick="handleAction{$id}('exportPDF')">
                                    <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M320-240h320v-80H320v80Zm0-160h320v-80H320v80ZM240-80q-33 0-56.5-23.5T160-160v-640q0-33 23.5-56.5T240-880h320l240 240v480q0 33-23.5 56.5T720-80H240Zm280-520v-200H240v640h480v-440H520ZM240-800v200-200 640-640Z"/></svg>
                                        {$txt4}
                                    </button>
                                    <div id='edit-button' class="has-secondary-dropdown">
                                        <button type="button" class="secondary-trigger" aria-haspopup="true">
                                            <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M200-200h57l391-391-57-57-391 391v57Zm-80 80v-170l528-527q12-11 26.5-17t30.5-6q16 0 31 6t26 18l55 56q12 11 17.5 26t5.5 30q0 16-5.5 30.5T817-647L290-120H120Zm640-584-56-56 56 56Zm-141 85-28-29 57 57-29-28Z"/></svg>
                                            {$txt5}
                                        </button>

                                        <svg id="turn-arrow2" tabindex="-1" xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="34px" fill="#000000"><path d="M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z"/></svg>
                                        <div class="secondary-dropdown">
                                            <button type="button" onclick="handleAction{$id}('kolonner')">
                                                <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M121-280v-400q0-33 23.5-56.5T201-760h559q33 0 56.5 23.5T840-680v400q0 33-23.5 56.5T760-200H201q-33 0-56.5-23.5T121-280Zm79 0h133v-400H200v400Zm213 0h133v-400H413v400Zm213 0h133v-400H626v400Z"/></svg>
                                                {$txt6}
                                            </button>
                                            <button type="button" onclick="handleAction{$id}('filtre')">
                                            <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M440-160q-17 0-28.5-11.5T400-200v-240L168-736q-15-20-4.5-42t36.5-22h560q26 0 36.5 22t-4.5 42L560-440v240q0 17-11.5 28.5T520-160h-80Zm40-308 198-252H282l198 252Zm0 0Z"/></svg>
                                                {$txt7}
                                            </button>
                                        </div>
                                    </div>

                                    <button type="button" onclick="handleAction{$id}('showSQL')">
                                        <svg xmlns="http://www.w3.org/2000/svg" height="24px" viewBox="0 -960 960 960" width="24px" fill="#000000"><path d="M560-160v-80h120q17 0 28.5-11.5T720-280v-80q0-38 22-69t58-44v-14q-36-13-58-44t-22-69v-80q0-17-11.5-28.5T680-720H560v-80h120q50 0 85 35t35 85v80q0 17 11.5 28.5T840-560h40v160h-40q-17 0-28.5 11.5T800-360v80q0 50-35 85t-85 35H560Zm-280 0q-50 0-85-35t-35-85v-80q0-17-11.5-28.5T120-400H80v-160h40q17 0 28.5-11.5T160-600v-80q0-50 35-85t85-35h120v80H280q-17 0-28.5 11.5T240-680v80q0 38-22 69t-58 44v14q36 13 58 44t22 69v80q0 17 11.5 28.5T280-240h120v80H280Z"/></svg>
                                        {$txt8}
                                    </button>
                                </div>
                            </div>
                        </th>
                    </tr>
HTML;
}

/**
 * Renders the footer of a datagrid table, including pagination controls and row count options.
 *
 * This function generates the HTML for the footer of the datagrid, including:
 * - A row count dropdown to allow users to select how many rows to display per page.
 * - Pagination controls to navigate between pages of data.
 * - A display of the current page status, showing the range of items currently displayed and the total item count.
 *
 * The function dynamically calculates the pagination details, such as the current page, total pages, and navigation status.
 * It also generates links to other pages, showing a range of pages around the current one, and includes "next" and "previous" buttons.
 *
 * @param string $id The unique identifier for the table. Used to generate dynamic IDs for the footer elements and form fields.
 * @param int $selectedrowcount The number of rows selected to display per page. Used to calculate pagination and to update the row count dropdown.
 * @param int $totalItems The total number of items in the dataset. Used to calculate the total number of pages and display the current item range.
 * @param int $rowCount The number of rows to display per page.
 * @param int $offset The current page offset, which determines the starting item in the current page.
 *
 * @return void Outputs the HTML structure of the table footer, including row count options, pagination controls, and page status.
 */
function render_table_footer($id, $selectedrowcount, $totalItems, $rowCount, $offset) {
    // Define the possible row count options
    $rowCounts = [50, 100, 250, 500, 1000, 999999999];

    // Build the options dynamically
    $options = '';
    foreach ($rowCounts as $count) {
        $selected = ($selectedrowcount == $count) ? 'selected' : '';
        $label = ($count == 999999999) ? 'Alle' : $count; // Use "Alle" for the max value
        $options .= "<option value=\"$count\" $selected>$label</option>";
    }

    // Calculate pagination details
    $currentPage = floor($offset / $selectedrowcount) + 1;
    $totalPages = ceil($totalItems / $selectedrowcount);
    $offsetFrom = $offset + 1;
    $offsetTo = min(array($totalItems, $selectedrowcount + $offset));
    $nextpage = min(array($totalItems, $offset + $selectedrowcount));
    $lastpage = max(array(0, $offset - $selectedrowcount));

    $nextpagestatus = $nextpage == $totalItems ? 'disabled' : '';
    $lastpagestatus = $offset == 0 ? 'disabled' : '';

    // Generate a subset of page links
    $pageLinks = '';
    $pageRange = 2; // Number of pages to show around the current page
    $startPage = max(1, $currentPage - $pageRange);
    $endPage = min($totalPages, $currentPage + $pageRange);

    if ($startPage > 1) {
        $pageLinks .= "<button class='navbutton' type='button' onclick='setOffset$id(0)'>1</button>";
        if ($startPage > 2) {
            $pageLinks .= "<span>...</span>";
        }
    }

    for ($i = $startPage; $i <= $endPage; $i++) {
        $pageOffset = ($i - 1) * $selectedrowcount;
        $isActiveStyle = ($i == $currentPage) ? "style='text-decoration: underline;'" : "";
        $pageLinks .= "<button type='button' onclick='setOffset$id($pageOffset)' $isActiveStyle class='navbutton'>$i</button>";
    }

    if ($endPage < $totalPages) {
        if ($endPage < $totalPages - 1) {
            $pageLinks .= "<span>...</span>";
        }
        $lastPageOffset = ($totalPages - 1) * $selectedrowcount;
        $pageLinks .= "<button type='button' onclick='setOffset$id($lastPageOffset)' class='navbutton'>$totalPages</button>";
    }

    // Output the footer with dynamic options
    global $sprog_id;
    $txt1 = lcfirst(findtekst('2767|Af', $sprog_id));
    $txt2 = findtekst('2125|Linjer pr. side', $sprog_id);
    // $offset is read from $_GET['offset'][$id] and never cast, so escape it before the heredoc.
    $offsetAttr = htmlspecialchars((string) $offset, ENT_QUOTES, 'UTF-8');

    echo <<<HTML
            <tr>
                <td colspan=100>
                    <input type='hidden' name="offset[$id]" value="$offsetAttr" size='4'>
                    <div id='footer-box'>
                        <span style='display: flex' id='page-status'>
                            $offsetFrom-$offsetTo&nbsp;{$txt1}&nbsp;$totalItems
                        </span>
                        |
                        <span>{$txt2} 
                            <select name="rowcount[$id]" onchange="this.form.submit()">
                                $options
                            </select> 
                        </span>
                        |
                        <span id='navbuttons'>
                            <button type='button' onclick="setOffset$id($lastpage)" class="navbutton" $lastpagestatus>
                                <svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#000000"><path d="M560-240 320-480l240-240 56 56-184 184 184 184-56 56Z"/></svg>
                            </button>
                            $pageLinks
                            <button type='button' onclick="setOffset$id($nextpage)" class="navbutton" $nextpagestatus>
                                <svg xmlns="http://www.w3.org/2000/svg" height="20px" viewBox="0 -960 960 960" width="20px" fill="#000000"><path d="M504-480 320-664l56-56 240 240-240 240-56-56 184-184Z"/></svg>
                            </button>
                        </span>
                    </div>
                </td>
            </tr>
HTML;
}


/**
 * Renders a row of the data table without highlighting search terms.
 *
 * This function iterates over the columns of the table, retrieves the appropriate value for each column from the data row, 
 * and applies a value getter and rendering function if defined. This version does not perform any search term highlighting.
 *
 * @param array $columns An array of column definitions. Each column typically includes properties such as `field`, `valueGetter` 
 *                       (a callback for custom value extraction), and `render` (a callback for custom rendering).
 * @param array $row The data row, which is an associative array where keys are column field names and values are the cell data.
 * @param array $searchTerms An associative array of search terms for each column, where the key is the column field and the value is the search term.
 *
 * @return void Outputs the HTML for each column's cell without any search term highlighting.
 */
/*
function render_table_row($columns, $row, $searchTerms) {
    foreach ($columns as $column) {
        $value = $column['valueGetter'](
            if_isset($row[$column['field']], ''), 
            $row,
            $column
        );
        $data = $column['render'](
            $value,
            $row, 
            $column
        );
        echo $data;
    }
}*/

/**
 * Renders a column setup form for a data table.
 *
 * This function generates an HTML form that allows users to configure which columns
 * should be visible in a table. It includes column position, field name, optional headers,
 * descriptions, width settings, and alignment options. The form also provides buttons 
 * to save changes or close the setup interface.
 *
 * @param string $id          The unique identifier for the table.
 * @param array  $columns     An array of currently selected columns for the table.
 * @param array  $all_columns An array of all available columns that can be displayed.
 * @param array  $hidden_columns Columns the SD-685 normalisation hid, listed so the user can see
 *                              them and switch them on.
 * 
 * @return void Outputs the HTML structure directly.
 */
function render_column_setup($id, $columns, $all_columns, $hidden_columns = array()) {

    global $sprog_id;
    $txt1 = findtekst('2761|Vælg hvilke felter der skal være synlige i tabellen', $sprog_id);
    $txt2 = findtekst('543|Felt', $sprog_id);
    $txt3 = findtekst('2762|Valgfri overskrift', $sprog_id);
    $txt4 = findtekst('2763|Valgfri beskrivelse', $sprog_id);
    $txt5 = findtekst('540|Feltbredde', $sprog_id);
    $txt6 = findtekst('541|Justering', $sprog_id);
    $txt7 = findtekst('3|Gem', $sprog_id);
    $txt8 = findtekst('2172|Luk', $sprog_id);
    
    echo <<<HTML
    <div class="datatable-wrapper" id="datatable-wrapper-$id">
        <form method="POST" action="">
            <div class="datatable-search-wrapper">
                <table class="datatable" id="datatable-$id" style="width: 100%;">
                    <tr><td colspan=100>{$txt1}</td></tr>
                    <tr><td colspan=100><hr></td></tr>
                    <tr>
                        <th>Pos</th>
                        <th>{$txt2}</th>
                        <th>{$txt3}</th>
                        <th>{$txt4}</th>
                        <th align='right' style='text-align: right;'>{$txt5}</th>
                        <th>{$txt6}</th>
                    </tr>
                    <tr><td colspan=100><hr></td></tr>
HTML;

    // Render table headers and input fields for column setup
    render_columns($id, $columns, $all_columns, $hidden_columns);

    echo <<<HTML
            <tr>
                <td colspan="100" align="right">
                    <button>{$txt7}</button>
                    <button type='button' onclick='updateQueryParameter("menu[$id]", "menu[$id]", "main");'>{$txt8}</button>
                </td>
            </tr>
                </table>
            </div>
        </form>
    </div>
HTML;
}


// Render table with highligthing
/*
* This function iterates over the columns of the table, retrieves the appropriate value for each column from the data row, 
* applies a value getter and rendering function if defined, and highlights any text that matches the search terms for the 
* relevant column. If no search terms are provided, it simply renders the value for each column.
*
* @param array $columns An array of column definitions. Each column typically includes properties such as `field`, `type`, 
*                       `valueGetter` (a callback for custom value extraction), and `render` (a callback for custom rendering).
* @param array $row The data row, which is an associative array where keys are column field names and values are the cell data.
* @param array $searchTerms An associative array of search terms for each column, where the key is the column field and the value is the search term.
*
* @return void Outputs the HTML for each column's cell, potentially with highlighted text based on search terms.
*/
function render_table_row($columns, $row, $searchTerms) {
    foreach ($columns as $column) {
        $field = $column["field"];
        $term = isset($searchTerms[$field]) ? strtolower($searchTerms[$field]) : '';
        $rawValue = isset($row[$field]) ? $row[$field] : '';

        // Optimize valueGetter call
        $value = isset($column['valueGetter']) && is_callable($column['valueGetter'])
            ? $column['valueGetter']($rawValue, $row, $column)
            : $rawValue;

        $textColumn = in_array($column['type'] ?? 'text', array('text', 'dropdown'), true);
        if ($textColumn) {
            $value = is_string($value) ? grid_text_html($value, $term, $GLOBALS['db_encode'] ?? 'UTF8') : $value;
        } elseif ($column["type"] == "number" && $term !== '' && mb_stripos((string)$value, $term, 0, 'UTF-8') !== false) {
            $value = preg_replace_callback(
                '/' . preg_quote($term, '/') . '/iu',
                function ($match) {
                    return '<span style="background-color:#FF0">' . $match[0] . '</span>';
                },
                (string)$value
            );
        }

        // Render the final data
        $data = isset($column['render']) && is_callable($column['render'])
            ? $column['render']($value, $row, $column)
            : ($textColumn ? $value : htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'));

        echo $data;
    }
}



/**
 * Renders a form that allows users to configure visible columns in a data table.
 *
 * This function generates the HTML structure for a table configuration form, where users can select which fields (columns)
 * should be visible in the data table. It includes options to modify column position, optional column headers and descriptions,
 * field width, and alignment. The form submits via POST to save the configuration.
 *
 * @param string $id The unique identifier for the table configuration. Used to generate dynamic IDs for form elements and buttons.
 * @param array $columns An array of columns that are currently visible in the table. This array contains column settings like field name, type, and visibility.
 * @param array $all_columns An array of all available columns in the data table, including those that may not be visible. This is used to allow toggling visibility.
 *
 * @return void Outputs the HTML for the column setup form, including the configuration table and buttons for saving and closing.
 */
/**
 * Renders the rows of the column setup form.
 *
 * @param string $id             The unique identifier for the table.
 * @param array  $columns        The columns to render as rows, in the user's order.
 * @param array  $all_columns    All code-defined columns, used for the field and text options.
 * @param array  $hidden_columns Columns the SD-685 normalisation hid, rendered with Pos '-' so the
 *                               user can see them and give one a position to switch it on.
 *
 * @return void Outputs the HTML rows directly.
 */
function render_columns($id, $columns, $all_columns, $hidden_columns = array()) {
    // Create all column options as a select
    $selectOptions = "";
    foreach ($all_columns as $column) {
        $selectOptions .= "<option value='$column[field]'>$column[field]</option>";
    }

    $i = 0;
    foreach ($columns as $column) {
        $i++;
        $width = $column['width'] * 100;
        $widthstyle = $column['width'] * 15;
        // SD-685: the input holds the user's own text; the code's (translated) text is
        // shown as a placeholder, so an empty field means "use the translation".
        $codeHeader = '';
        $codeDescription = '';
        foreach ($all_columns as $allColumn) {
            $allField = isset($allColumn['field']) ? $allColumn['field'] : null;
            $columnField = isset($column['field']) ? $column['field'] : null;
            if ($allField === $columnField) {
                $codeHeader = isset($allColumn['headerName']) ? $allColumn['headerName'] : '';
                $codeDescription = isset($allColumn['description']) ? $allColumn['description'] : '';
                break;
            }
        }
        // The stored per-user texts are echoed straight back into value='...' here, so the
        // kolonner editor is a second sink for the same stored XSS as the header row. They are
        // posted back on save, so they are escaped without decoding; the placeholders are display only.
        $customHeaderSafe      = grid_html_exact($column['customHeaderName']);
        $customDescriptionSafe = grid_html_exact($column['customDescription']);
        $codeHeaderSafe        = grid_html($codeHeader);
        $codeDescriptionSafe   = grid_html($codeDescription);
        $alignSafe             = grid_align($column['align']);
        echo <<<HTML
            <tr>
                <td>
                    <div style="display: flex">
                        <input type='text' name='rows[$id][$i][pos]' value='{$i}' class="inputbox" size='4'>
                        <!-- UP -->
                        <button type="button" onclick="adjustValue('rows[$id][$i][pos]', -2)" class="move-buttons">
                            <svg xmlns="http://www.w3.org/2000/svg" height="15px" viewBox="0 -960 960 960" width="20px" fill="#000000"><path d="M444-192v-438L243-429l-51-51 288-288 288 288-51 51-201-201v438h-72Z"/></svg>
                        </button>
                        <!-- DOWN -->
                        <button type="button" onclick="adjustValue('rows[$id][$i][pos]', 2)" class='move-buttons'>
                            <svg xmlns="http://www.w3.org/2000/svg" height="15px" viewBox="0 -960 960 960" width="20px" fill="#000000"><path d="M444-768v438L243-531l-51 51 288 288 288-288-51-51-201 201v-438h-72Z"/></svg>
                        </button>
                        <!-- DELETE -->
                        <button type="button" onclick="document.getElementsByName('rows[$id][$i][pos]')[0].value='-'; document.getElementsByName('rows[$id][$i][pos]')[0].form.submit();" class='move-buttons'>
                            <svg xmlns="http://www.w3.org/2000/svg" height="15px" viewBox="0 -960 960 960" width="20px" fill="#000000"><path d="M312-144q-29.7 0-50.85-21.15Q240-186.3 240-216v-480h-48v-72h192v-48h192v48h192v72h-48v479.57Q720-186 698.85-165T648-144H312Zm336-552H312v480h336v-480ZM384-288h72v-336h-72v336Zm120 0h72v-336h-72v336ZM312-696v480-480Z"/></svg>
                        </button>
                    </div>
                </td>
                <td>
                    <select name='rows[$id][$i][field]' class="inputbox">
                        <option value='$column[field]'>$column[field]</option>
                        {$selectOptions}
                    </select>
                </td>
                <td>
                    <input type='text' name='rows[$id][$i][customHeaderName]' value='{$customHeaderSafe}' placeholder='{$codeHeaderSafe}' class="inputbox">
                </td>
                <td>
                    <input type='text' name='rows[$id][$i][customDescription]' value='{$customDescriptionSafe}' placeholder='{$codeDescriptionSafe}' class="inputbox">
                </td>
                <td align='right'>
                    <input type='number' name='rows[$id][$i][width]' value='{$width}' size='{$widthstyle}' class="inputbox" onchange="this.size = this.value*0.15;">
                </td>
                <td align='left'>
                    <select name='rows[$id][$i][align]' class="inputbox">
                        <option value='{$alignSafe}'>{$alignSafe}</option>
                        <option value='left'>left</option>
                        <option value='center'>center</option>
                        <option value='right'>right</option>
                    </select>
                </td>
                <td style="width: 100%;"></td> <!-- Empty cell takes up all the space -->
            </tr>
HTML;
    }
    
    // SD-685 review: a column the normalisation hid because the setup predates it. Pos '-' keeps
    // it hidden on save, and giving it a number switches it on; the marker is posted so the row
    // stays identifiable as "added since the setup" until the user makes it their own.
    foreach ($hidden_columns as $hidden) {
        $hiddenField = isset($hidden['field']) ? (string)$hidden['field'] : '';
        if ($hiddenField === '') continue;
        $i++;
        // A stored row round-trips through this form, so nothing taken from it is trusted for
        // output: the field and the alignment are escaped and the width is cast to a number.
        $hiddenFieldHtml = htmlspecialchars($hiddenField, ENT_QUOTES, 'UTF-8');
        $hiddenWidth = isset($hidden['width']) ? (float)$hidden['width'] : 1;
        $width = (int)round($hiddenWidth * 100);
        $widthstyle = (int)max(1, round($hiddenWidth * 15));
        $hiddenAlign = isset($hidden['align']) ? (string)$hidden['align'] : 'left';
        $hiddenAlignHtml = htmlspecialchars($hiddenAlign, ENT_QUOTES, 'UTF-8');
        $codeHeader = '';
        $codeDescription = '';
        foreach ($all_columns as $allColumn) {
            if (isset($allColumn['field']) && $allColumn['field'] === $hiddenField) {
                $codeHeader = isset($allColumn['headerName']) ? (string)$allColumn['headerName'] : '';
                $codeDescription = isset($allColumn['description']) ? (string)$allColumn['description'] : '';
                break;
            }
        }
        $codeHeaderHtml = grid_html($codeHeader);
        $codeDescriptionHtml = grid_html($codeDescription);
        echo <<<HTML
            <tr>
                <td>
                    <input type='text' name='rows[$id][$i][pos]' value='-' class="inputbox" size='4'>
                    <input type='hidden' name='rows[$id][$i][addedSinceSetup]' value='1'>
                </td>
                <td>
                    <select name='rows[$id][$i][field]' class="inputbox">
                        <option value='{$hiddenFieldHtml}'>{$hiddenFieldHtml}</option>
                        {$selectOptions}
                    </select>
                </td>
                <td>
                    <input type='text' name='rows[$id][$i][customHeaderName]' class="inputbox" placeholder='{$codeHeaderHtml}'>
                </td>
                <td>
                    <input type='text' name='rows[$id][$i][customDescription]' class="inputbox" placeholder='{$codeDescriptionHtml}'>
                </td>
                <td align='right'>
                    <input type='number' name='rows[$id][$i][width]' value='{$width}' size='{$widthstyle}' class="inputbox">
                </td>
                <td align='left'>
                    <select name='rows[$id][$i][align]' class="inputbox">
                        <option value='{$hiddenAlignHtml}'>{$hiddenAlignHtml}</option>
                        <option value='left'>left</option>
                        <option value='center'>center</option>
                        <option value='right'>right</option>
                    </select>
                </td>
                <td style="width: 100%;"></td>
            </tr>
HTML;
    }

    // Newline for new items
    $i++;
    echo <<<HTML
    <tr><td colspan=100><hr></td></tr>
    <tr>
        <td>
            <input type='text' name='rows[$id][$i][pos]' value='{$i}' class="inputbox" size='4'>
        </td>
        <td>
            <select name='rows[$id][$i][field]' class="inputbox">
                <option value=''></option>
                {$selectOptions}
            </select>
        </td>
        <td>
            <input type='text' name='rows[$id][$i][customHeaderName]' class="inputbox">
        </td>
        <td>
            <input type='text' name='rows[$id][$i][customDescription]' class="inputbox">
        </td>
        <td align='right'>
            <input type='number' name='rows[$id][$i][width]' value="100" size='10' class="inputbox">
        </td>
        <td align='left'>
            <select name='rows[$id][$i][align]' class="inputbox">
                <option value='left'>left</option>
                <option value='center'>center</option>
                <option value='right'>right</option>
            </select>
        </td>
    </tr>
HTML;
}

/**
 * Saves the column setup configuration for a user.
 *
 * This function processes the submitted column configuration, filters out invalid rows,
 * sorts them by their position, and then stores the updated configuration in the database 
 * under the user's settings. The function assumes that the column data is sent via a 
 * POST request, specifically the 'rows' parameter, which is an array of column definitions.
 * 
 * The columns are filtered to ensure they have a valid 'pos' value (numeric and not null),
 * sorted by 'pos', and then the 'pos' field is removed before the data is saved.
 * Additionally, the width of each column is normalized by dividing it by 100.
 * 
 * @param string $id The unique identifier for the column setup. This is used to access specific column data in the $_POST array.
 * 
 * @return void Outputs nothing, but updates the column setup in the database for the current user.
 */
function save_column_setup($id) {
    global $bruger_id;

    $rows = $_POST['rows'][$id];

    // SD-685: a row is kept when it names a field. The header is no longer required -
    // an empty custom header means "use the code's (translated) header" - and the
    // delete button ('-') now records the column as hidden instead of dropping the row,
    // because the code, not this list, defines which columns exist.
    $rows = array_filter($rows, function ($row) {
        if (empty($row['field'])) {
            return false;
        }
        return isset($row['pos']) && $row['pos'] !== null && ($row['pos'] === '-' || is_numeric($row['pos']));
    });

    // Sort the visible rows by 'pos'; hidden rows keep their relative order at the end
    usort($rows, function ($a, $b) {
        $aHidden = ($a['pos'] === '-');
        $bHidden = ($b['pos'] === '-');
        if ($aHidden !== $bHidden) {
            return $aHidden ? 1 : -1;
        }
        if ($a['pos'] == $b['pos']) {
            return 0;
        }
        return ($a['pos'] < $b['pos']) ? -1 : 1;
    });

    // Remove the 'pos' key, normalise the width and record the resulting visibility
    $rows = array_map(function ($row) {
        $hidden = ($row['pos'] === '-');
        unset($row['pos']);
        if (isset($row['width']) && $row['width'] !== '') {
            $row["width"] = $row["width"] / 100;
        }
        $row["visible"] = !$hidden;
        return $row;
    }, $rows);

    // A field the user re-added in the editor is visible again: drop its stale hidden row,
    // otherwise the hidden copy keeps winning the first-occurrence lookup in the merge.
    $visibleFields = array();
    foreach ($rows as $row) {
        if (!empty($row['visible'])) {
            $visibleFields[$row['field']] = true;
        }
    }
    $rows = array_values(array_filter($rows, function ($row) use ($visibleFields) {
        return !empty($row['visible']) || !isset($visibleFields[$row['field']]);
    }));

    // Print the result
    // SD-685: the editor only renders the visible columns, so a column this user hid
    // earlier is not part of the POST at all. Keep exactly those stored rows, otherwise
    // the hidden column would come back on the next page load. A *visible* stored row the
    // POST does not mention was replaced by another field in the editor instead, and must
    // not be restored with its old position, width and custom text.
    $postedFields = array();
    foreach ($rows as $row) {
        $postedFields[$row['field']] = true;
    }
    $stored = db_fetch_array(db_select("SELECT column_setup FROM datatables WHERE user_id = $bruger_id AND tabel_id = '".db_escape_string($id)."'", __FILE__ . " line " . __LINE__));
    $storedRows = ($stored && isset($stored['column_setup'])) ? json_decode($stored['column_setup'], true) : array();
    if (is_array($storedRows)) {
        foreach ($storedRows as $storedRow) {
            if (!empty($storedRow['field']) && !isset($postedFields[$storedRow['field']])
                    && isset($storedRow['visible']) && $storedRow['visible'] === false) {
                $rows[] = $storedRow;
            }
        }
    }

    $columns_json = db_escape_string(json_encode($rows));
    db_modify("UPDATE datatables SET column_setup = '$columns_json' WHERE user_id = $bruger_id AND tabel_id='".db_escape_string($id)."'", __FILE__ . " line " . __LINE__);
}

/**
 * Renders the filter setup form for selecting active filters.
 *
 * This function generates an HTML form that allows the user to select which filters should be active for a data table.
 * It includes checkboxes for each available filter and a "Save" button to save the selected filter setup. 
 * The function utilizes the `render_filters` helper function to display the filters.
 *
 * @param string $id The unique identifier for the filter setup. Used for dynamically generating element IDs and names.
 * @param array $filters An array of filters currently applied or active, including filter names and options.
 * @param array $all_filters An array of all available filters to choose from.
 *
 * @return void Outputs the full HTML form for setting up filters. No value is returned.
 */
function render_filter_setup($id, $filters, $all_filters) {

    global $sprog_id;
    $txt1 = findtekst('2764|Vælg hvilke filtre der skal være aktive', $sprog_id);
    $txt2 = findtekst('2765|Markér alle', $sprog_id);
    $txt3 = findtekst('2766|Fjern alle', $sprog_id);
    $txt4 = findtekst('3|Gem', $sprog_id);
    $txt5 = findtekst('2172|Luk', $sprog_id);

    echo <<<HTML
    <div class="datatable-wrapper" id="datatable-wrapper-$id">
        <form method="POST" action="">
            <div class="datatable-search-wrapper">
                {$txt1} <br><hr>
                <div id='filter-wrapper'>
HTML;

    // Render table headers
    render_filters($id, $filters, $all_filters);

    echo <<<HTML
                </div>
                <hr>
                <div style='display: flex; justify-content: flex-end; gap: 5px;'>
                    <button class="select">{$txt2}</button>
                    <button class="deselect">{$txt3}</button>
                    <button>{$txt4}</button>
                    <button type='button' onclick='updateQueryParameter("menu[$id]", "menu[$id]", "main");'>{$txt5}</button>
                    <script>
                        const checkboxes = document.querySelectorAll('[type="checkbox"]');
                        document.querySelector('.select').addEventListener('click', function(event) {
                            event.preventDefault();
                            checkboxes.forEach(checkbox => checkbox.checked = true);
                        });
                        document.querySelector('.deselect').addEventListener('click', function(event) {
                            event.preventDefault();
                            checkboxes.forEach(checkbox => checkbox.checked = false);
                        });
                    </script>
                </div>
                <div style="height: 2rem;"></div>
            </div>
        </form>
    </div>
HTML;
}

/**
 * Renders individual filters and their options as checkboxes.
 *
 * This function outputs the HTML for each filter, displaying its name, join operator, and a list of options with checkboxes.
 * Each option represents a potential filter to be applied to the data table.
 * 
 * @param string $id The unique identifier for the filter setup.
 * @param array $filters An array of active filters, each containing a name, join operator, and options.
 * @param array $all_filters An array of all available filters to choose from (not directly used in this function).
 *
 * @return void Outputs the HTML for displaying the filters with checkboxes.
 */
function render_filters($id, $filters, $all_filters) {
    $i = 0;
    foreach ($filters as $filter) {
        $i++;
        echo <<<HTML
        <div>
            <span><b>{$filter["filterName"]} ({$filter["joinOperator"]})</b></span>
HTML;
        foreach ($filter["options"] as $filterItem) {
            // SD-685: the field is keyed by filterKey/optionKey where the page declares
            // them; the display text is only a fallback, so a translation can no longer
            // detach a stored selection from its checkbox.
            $groupKey  = isset($filter['filterKey']) ? $filter['filterKey'] : $filter["filterName"];
            $optionKey = isset($filterItem['optionKey']) ? $filterItem['optionKey'] : $filterItem["name"];
            // SD-686: submit unticked options too, so turning a declared default off persists.
            print "<div><label><input type='hidden' name='filter[$id][$groupKey][$optionKey]' value=''><input type='checkbox' $filterItem[checked] name='filter[$id][$groupKey][$optionKey]'>$filterItem[name]</label></div>";
        }

        echo <<<HTML
        </div>
HTML;
    }
}

/**
 * Saves the selected filter setup to the database.
 *
 * This function processes the POST data to determine which filters have been selected by the user.
 * It updates the filter setup in the database by encoding the selected filters into JSON format.
 * The function recursively replaces any "on" values with "checked" for the filter options before saving.
 *
 * @param string $id The unique identifier for the filter setup, used to access the corresponding filter data in the POST request.
 *
 * @return void Outputs nothing but updates the filter setup in the database for the current user.
 */
function save_filter_setup($id) {
    global $bruger_id;

    // Get the filter data from POST
    $rows = if_isset($_POST['filter'][$id], array());

    // Recursive function to replace "on" with "checked"
    foreach ($rows as $key => &$value) {
        if (is_array($value)) {
            foreach ($value as $subKey => &$subValue) {
                if (is_array($subValue)) {
                    foreach ($subValue as $optionKey => &$optionValue) {
                        if ($optionValue === "on") {
                            $optionValue = "checked";
                        }
                    }
                } elseif ($subValue === "on") {
                    $subValue = "checked";
                }
            }
        } elseif ($value === "on") {
            $value = "checked";
        }
    }

    // Encode the updated rows as JSON and escape it for the database
    $filter_json = db_escape_string(json_encode($rows));

    // Save the updated JSON to the database
    db_modify("UPDATE datatables SET filter_setup = '$filter_json' WHERE user_id = $bruger_id AND tabel_id='".db_escape_string($id)."'", __FILE__ . " line " . __LINE__);
}

/**
 * Outputs CSS styles for the data table and search interface.
 *
 * This function generates a block of CSS to style the data table and its components, including 
 * the table wrapper, header, body, and footer. It also adds custom styles for various table 
 * states such as hover effects, alternating row colors, and search input fields.
 * 
 * - The table header and footer are styled to remain sticky at the top and bottom of the table, respectively.
 * - Alternating row colors are applied for better readability.
 * - A hover effect is applied to rows for interaction feedback.
 * - The "sortable" class is applied to table headers to indicate that columns are sortable.
 * 
 * The generated CSS is embedded within the page to directly style the table and related elements.
 *
 * @return void Outputs the embedded CSS for styling the data table and search functionality.
 */
function render_search_style() {
    global $bgcolor, $bgcolordark;
    echo <<<STYLE
    <style>
        /* ==========================================================================
         * DATATABLE WRAPPER AND TABLE STYLES
         * Sawaneh- Modified 2025-11-25: Footer stays at bottom of viewport
         * ========================================================================== */
        .datatable-wrapper {
            margin-bottom: 5px;
            overflow-x: auto;
            overflow-y: auto;
            position: relative;
            height: 100%;
            width: 100%;
        }
        .datatable {
            border-collapse: collapse;
            width: 100%;
            height: 100%; /* Table fills the wrapper height */
        }
        .datatable thead {
            position: sticky;
            top: 0;
            z-index: 2;
            text-align: left;
            border-bottom: 2px solid $bgcolordark;
        }
        .datatable thead tr,
        .datatable thead th {
            background-color: $bgcolor;
        }
        .datatable tbody {
            /* No special styling needed - will expand naturally */
        }
        .datatable tfoot {
            position: sticky;
            bottom: 0;
            z-index: 2;
            background-color: #f4f4f4;
            border-top: 2px solid #ddd;
        }
        .datatable tfoot tr,
        .datatable tfoot td {
            background-color: #f4f4f4;
        }
        /* ========================================================================== */
        .datatable tbody tr:nth-child(2n) {
            background-color: #e0e0f0;
        }
        .datatable tbody tr:hover {
            outline: 2px solid #b2b2b2;
            background-color: #f9f9f9;
            cursor: pointer;
        }
        /* ==========================================================================
         * FILLER ROW STYLES - Added 2025-11-25
         * Filler rows should be invisible and not interactive
         * ========================================================================== */
        .datatable tbody tr.filler-row {
            background-color: transparent !important;
            pointer-events: none;
        }
        .datatable tbody tr.filler-row:nth-child(2n) {
            background-color: transparent !important;
        }
        .datatable tbody tr.filler-row:hover {
            outline: none;
            background-color: transparent !important;
            cursor: default;
        }
        .datatable tbody tr.filler-row td {
            height: 100%; /* Filler row expands to fill remaining space */
        }
        /* ========================================================================== */
        .datatable-search-wrapper input {
            width: 100%;
        }
        .datatable tr td {
            padding-right: 4px;
        }
        .datatable tr a {
            color: inherit;
        }
        .datatable .sortable {
            text-decoration: underline;
            cursor: pointer;
            -webkit-touch-callout: none; /* iOS Safari */
              -webkit-user-select: none; /* Safari */
               -khtml-user-select: none; /* Konqueror HTML */
                 -moz-user-select: none; /* Old versions of Firefox */
                  -ms-user-select: none; /* Internet Explorer/Edge */
                      user-select: none; /* Non-prefixed version, currently
                                            supported by Chrome, Edge, Opera and Firefox */
        }
        .datatable .sortable-td:hover .sortable {
            color: #114691;
            transition: color 0.2s ease-in-out;
        }

    </style>
STYLE;
    echo grid_print_style();
}

/**
 * Outputs CSS styles for dropdown and table footer elements.
 *
 * This function generates a block of CSS that defines the styling for dropdown menus, 
 * including the main dropdown and secondary dropdowns within a table. It also styles 
 * elements in the table footer and ensures that dropdown menus are responsive and 
 * accessible within the viewport.
 * 
 * - Dropdown menus are styled to appear with a box shadow and to show on hover.
 * - A secondary dropdown is positioned relative to the parent dropdown, and it appears when hovering over the parent.
 * - The footer is styled with navigation buttons that adjust their cursor behavior based on their disabled state.
 * - Arrows for dropdown indicators are animated to rotate on hover.
 * 
 * The generated CSS is embedded directly into the page for styling the dropdowns, footer, 
 * and other table-related UI elements.
 *
 * @return void Outputs the embedded CSS for styling the dropdown menus and table footer.
 */
function render_dropdown_style() {
    echo <<<STYLE
    <style>
        tbody {
            min-height: 300px;
        }
        .dropdown {
            position: relative;
            display: inline-block;
        }
        .dropdown-content {
            display: none;
            position: absolute;
            left: 0; /* Align dropdown to the left by default */
            background-color: white;
            box-shadow: 0px 8px 16px rgba(0, 0, 0, 0.2);
            z-index: 100;
            min-width: 150px; /* Increase width slightly for readability */
        }
        .dropdown-content button, .dropdown-content #edit-button {
            font-weight: normal;
            background: none;
            border: none;
            padding: 10px;
            box-sizing: border-box;
            text-align: left;
            width: 100%;
            cursor: pointer;
            display: flex;
            align-items: center;
        }
        .dropdown-content button:hover, .dropdown-content #edit-button:hover {
            background-color: #f1f1f1;
        }
        .dropdown-content button svg, .dropdown-content #edit-button svg {
            height: 17px;
        }
        .dropdown:hover .dropdown-content, .dropdown:focus-within .dropdown-content {
            display: block;
        }
        /* The trigger is a native button so the menu can be reached by keyboard; keep it looking like the bare icon. */
        .dropdown-trigger {
            background: none;
            border: none;
            padding: 0;
            margin: 0;
            cursor: pointer;
            display: inline-flex;
        }
        /* Ensure the dropdown stays within the viewport */
        .dropdown-content {
            right: auto; /* Ensure it's not forced to align right */
            transform: translateX(0); /* Default translation */
        }
        .dropdown:hover .dropdown-content, .dropdown:focus-within .dropdown-content {
            left: auto; /* Reset alignment if it's clipped */
            right: 0; /* Move to the right edge if needed */
        }
        tfoot tr td #footer-box {
            display: flex;
            align-items: center;
            gap: 10px;
            justify-content: flex-end;
        }
        tfoot tr td #footer-box button {
            padding: 0;
        }

        tfoot tr td #footer-box button:not(:disabled) {
            cursor: pointer;
        }
        tfoot tr td #footer-box button.navbutton {
            height: 24px;
            width: 24px;
        }
        tfoot tr td #footer-box #navbuttons {
            display: flex;
            align-items: center;
            gap: 3px;
        }
        .has-secondary-dropdown {
            position: relative;
            display: flex;
            justify-content: space-between;
        }
        .has-secondary-dropdown span {
            display: flex;
            aling-items: center;
        }
        .has-secondary-dropdown .secondary-dropdown {
            display: none;
            position: absolute;
            left: -150px; /* Align secondary dropdown to the left */
            top: 0;
            background-color: white;
            box-shadow: 0px 8px 16px rgba(0, 0, 0, 0.2);
            z-index: 2;
            min-width: 150px;
        }
        .has-secondary-dropdown:hover .secondary-dropdown, .has-secondary-dropdown:focus-within .secondary-dropdown {
            display: block;
        }
        /* Native button so the submenu can be reached by keyboard; undo the generic menu-button box so it keeps the old span look. */
        .has-secondary-dropdown > .secondary-trigger {
            display: flex;
            align-items: normal;
            width: auto;
            padding: 0;
        }
        .has-secondary-dropdown > .secondary-trigger:hover {
            background: none;
        }
        .secondary-dropdown button {
            background: none;
            border: none;
            padding: 10px;
            text-align: left;
            width: 100%;
            cursor: pointer;
        }
        .secondary-dropdown button:hover {
            background-color: #f1f1f1;
        }
        #turn-arrow, #turn-arrow2 {
            transition: transform 0.1s ease-in-out;
        }
        .dropdown:hover #turn-arrow, .dropdown:focus-within #turn-arrow, .has-secondary-dropdown:hover #turn-arrow2, .has-secondary-dropdown:focus-within #turn-arrow2 {
            transform: rotate(90deg);
        }

    </style>
STYLE;
}

/**
 * Outputs CSS styles for the filter editing layout.
 *
 * This function generates a block of CSS that defines the layout and style for the 
 * filter editing interface. The `#filter-wrapper` is styled to be a flexible container 
 * with space between filter items, making it responsive and properly spaced.
 * 
 * - The filters are arranged using Flexbox with a gap of 2em between elements.
 * 
 * The generated CSS is embedded directly into the page to style the filter editing layout.
 *
 * @return void Outputs the embedded CSS for styling the filter editing layout.
 */
function render_filter_edit_style() {
    echo <<<STYLE
    <style>
        #filter-wrapper {
            display: flex;
            width: 100%;
            gap: 2em;
            /*justify-content: space-between*/
        }
    </style>
STYLE;
}

/**
 * Outputs CSS styles for column editing interface buttons.
 *
 * This function generates a block of CSS to style the buttons used for column movement 
 * in the editing interface. The `.move-buttons` class is styled for minimal visual 
 * presence, while still providing a functional button for column adjustment.
 * 
 * - The buttons are styled to have no background or border, with a small height and 
 *   a pointer cursor to indicate interactivity.
 * 
 * The generated CSS is embedded directly into the page to style the column editing buttons.
 *
 * @return void Outputs the embedded CSS for styling the column edit buttons.
 */
function render_column_edit_style() {
    echo <<<STYLE
    <style>
        .move-buttons {
            margin: 0;
            padding: 0;
            border: none;
            background-color: #00000000;
            height: 15px;
            cursor: pointer;
            /*display: none;*/
        }
    </style>
STYLE;
}


/**
 * Outputs JavaScript code for handling various actions within the dropdown menu.
 *
 * This function generates a block of JavaScript code that provides functionalities
 * for different actions within a dropdown interface associated with a specific table.
 * It includes handling for showing SQL queries, clearing search fields, exporting
 * data to CSV and PDF, and managing the scroll position of the table.
 *
 * Supported actions:
 * - 'showSQL': Displays the SQL query in a table.
 * - 'clear': Clears the input fields matching the search pattern and submits the form.
 * - 'exportCSV': Exports the table data to a CSV file.
 * - 'exportPDF': Exports the table data to a PDF file.
 * - 'kolonner': Submits a form with the action to manage columns.
 * - 'filtre': Submits a form with the action to manage filters.
 *
 * Additionally, this function handles saving and restoring the scroll position
 * of the table to ensure a consistent user experience.
 *
 * @param string $id The unique identifier for the table, used to target specific elements in the DOM.
 * @param string $query The SQL query to display when the 'showSQL' action is triggered.
 * @return void Outputs the embedded JavaScript for handling dropdown actions and table behavior.
 */
function render_dropdown_script($id, $query) {
    $escapedQuery = addslashes($query);

    echo <<<SCRIPT
    <script>
        function handleAction$id(action) {
            if (action === 'showSQL') {
                const tbody = document.querySelector('div#datatable-wrapper-$id.datatable-wrapper form div.datatable-search-wrapper table#datatable-$id.datatable tbody');
                tbody.innerHTML = `<pre>$escapedQuery</pre>`;
                tbody.innerHTML += '<b><a href="' + window.location.href.split('?')[0] + '">back</a></b>';

            } else if (action === 'clear') {
              // Redirect to the base URL with clear_grid parameter to delete the datatable entry
               // window.location.href = window.location.href.split('?')[0] + '?clear_grid=$id';
                 
                 // Select all input fields matching the name pattern `search[test][...]`
                const searchFields = document.querySelectorAll('input[name^="search[$id]"]');
                console.log(searchFields);

                // Loop through each field and clear its value
                searchFields.forEach(field => {
                    field.value = "";
                });

                searchFields[0].form.submit();

            } else if (action === 'exportCSV') {
                // Get the table element
                const table = document.querySelector('div#datatable-wrapper-$id.datatable-wrapper form div.datatable-search-wrapper table#datatable-$id.datatable');

                if (!table) {
                    alert('Error: Table not found.');
                    return;
                }

                // Clone the table to avoid modifying the original
                const cleanTable = table.cloneNode(true);

                // Remove the second <tr> in the <thead>
                const thead = cleanTable.querySelector('thead');
                if (thead) {
                    const rows = thead.querySelectorAll('tr');
                    if (rows.length > 1) {
                        thead.removeChild(rows[1]); // Remove the second <tr>
                    }
                }

                // Remove filler rows
                const fillerRows = cleanTable.getElementsByClassName('filler-row');
                while (fillerRows[0]) {
                    fillerRows[0].parentNode.removeChild(fillerRows[0]);
                }

                // Keep only the 'page-status' element in the footer-box
                const footerBox = cleanTable.querySelector('#footer-box');
                if (footerBox) {
                    const pageStatus = footerBox.querySelector('#page-status');
                    footerBox.innerHTML = ''; // Clear all content
                    if (pageStatus) {
                        footerBox.appendChild(pageStatus); // Keep only the 'page-status'
                    }
                }

                // Extract rows from the cleaned table
                const rows = Array.from(cleanTable.querySelectorAll('tr'));

                // Convert rows to CSV format
                const csvContent = rows
                    .map(row => {
                        const cells = Array.from(row.querySelectorAll('th, td'));
                        return cells.map(cell => {
                            // Escape quotes and handle special characters
                            return '"' + cell.textContent.replace(/"/g, '""') + '"';
                        }).join(',');
                    })
                    .join('\\n'); // Escape newline properly

                // Create a Blob from the CSV content
                const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });

                // Create a download link
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = url;
                a.download = 'datagrid_$id.csv';
                a.style.display = 'none';

                // Append the link to the document, click it, and remove it
                document.body.appendChild(a);
                a.click();
                document.body.removeChild(a);

            } else if (action === 'exportPDF') {
                const table = document.querySelector('div#datatable-wrapper-$id.datatable-wrapper form div.datatable-search-wrapper table#datatable-$id.datatable');

                if (!table) {
                    alert('Error: Table not found.');
                    return;
                }

                const PDFname = prompt('PDF tekst');

                // Clone the table to avoid modifying the original
                const printableTable = table.cloneNode(true);

                // Remove the second <tr> in the <thead>
                const thead = printableTable.querySelector('thead');
                if (thead) {
                    const rows = thead.querySelectorAll('tr');
                    if (rows.length > 1) {
                        thead.removeChild(rows[1]); // Remove the second <tr>
                    }
                }

                var paras = printableTable.getElementsByClassName('filler-row');

                while(paras[0]) {
                    paras[0].parentNode.removeChild(paras[0]);
                }


                // Remove all elements except the one with id 'page-status'
                const footerBox = printableTable.querySelector('#footer-box');
                if (footerBox) {
                    const pageStatus = footerBox.querySelector('#page-status');
                    footerBox.innerHTML = ''; // Clear all content
                    if (pageStatus) {
                        footerBox.appendChild(pageStatus); // Keep only the 'page-status'
                    }
                }
                
                // Create a new print window
                const printWindow = window.open('', '_blank');
                printWindow.document.open();

                const html = printableTable.outerHTML;

                // Write the HTML content for the print window
                printWindow.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Export PDF</title>
                        <style>
                            table {
                                width: 100%;
                                border-collapse: collapse;
                            }
                            th, td {
                                border: 1px solid black;
                                padding: 8px;
                                text-align: left;
                            }
                            th {
                                background-color: #f2f2f2;
                            }
                        </style>
                    </head>
                    <body>
                        <h1>\${PDFname}</h1>
                        \${html}
                    </body>
                    </html>
                `);

                // Print the content
                printWindow.print();

                // Close the print window after printing
                printWindow.onmousemove = (e) => printWindow.close();
            } else if (action === 'kolonner') {
                const field = document.getElementsByName('menu[$id]')[0];
                field.value = 'kolonner';
                field.form.submit();

            } else if (action === 'filtre') {
                const field = document.getElementsByName('menu[$id]')[0];
                field.value = 'filtre';
                field.form.submit();
            }

        }

        document.addEventListener("DOMContentLoaded", function() { 
            console.log('CONTENT LOAD');
            var element = document.getElementById('datatable-wrapper-$id');
            var scrollpos = localStorage.getItem('scrollpos-datatable-$id');
            if (scrollpos && element) {
                element.scrollTo(0, parseInt(scrollpos, 10));
            }
            
            // Reset offset to 0 when pressing Enter in search fields
            var searchFields = document.querySelectorAll('input[name^="search[$id]"]');
            searchFields.forEach(function(field) {
                field.addEventListener('keypress', function(e) {
                    if (e.key === 'Enter') {
                        var offsetField = document.getElementsByName('offset[$id]')[0];
                        if (offsetField) {
                            offsetField.value = '0';
                        }
                    }
                });
            });
        });

function saveScrollPosition() {
    var element = document.getElementById('datatable-wrapper-$id');
    if (element) {
        var scrollKey = 'scrollpos-datatable-$id';
        localStorage.setItem(scrollKey, element.scrollTop);
        console.log('Scroll position saved:', element.scrollTop);
    }
}

document.addEventListener("visibilitychange", function() {
    if (document.visibilityState === 'hidden') {
        saveScrollPosition();
    }
});

window.addEventListener("beforeunload", function() {
    saveScrollPosition();
});


    </script>
SCRIPT;
}

/**
 * Outputs JavaScript code for setting the offset value in pagination.
 *
 * This function generates JavaScript code that allows for setting a new offset value
 * for pagination. It retrieves the offset value, updates the corresponding input field,
 * and submits the form to apply the change in pagination.
 *
 * @param string $id The unique identifier for the table, used to target specific pagination elements in the DOM.
 * @return void Outputs the embedded JavaScript for updating the pagination offset.
 */
function render_pagination_script($id) {
    echo <<<SCRIPT
    <script>
        function setOffset$id(offset) {
            const offsetBox = document.getElementsByName('offset[$id]')[0];
            offsetBox.value=offset;
            offsetBox.form.submit();
        }
    </script>
SCRIPT;
}

/**
 * Outputs JavaScript code for setting the sort order for a table column.
 *
 * This function generates JavaScript code to toggle the sort order of a table column
 * based on the user's interaction. It updates the sort input field with the selected
 * column and the desired sort direction (ascending or descending), and submits the form
 * to apply the sorting.
 *
 * @param string $id The unique identifier for the table, used to target specific sort elements in the DOM.
 * @return void Outputs the embedded JavaScript for updating the sort order.
 */
function render_sort_script($id) {
    echo <<<SCRIPT
    <script>
        function setSort$id(header, defaultDir) {
            const sortBox = document.getElementsByName('sort[$id]')[0];
            const parts = sortBox.value.trim().split(/\s+/);
            const currentDir = (parts[1] || 'asc').toLowerCase() === 'desc' ? 'desc' : 'asc';
            let dir;
            if (parts[0] === header) {
                dir = currentDir === 'desc' ? 'asc' : 'desc';
            } else {
                dir = defaultDir === 'desc' ? 'desc' : 'asc';
            }
            sortBox.value = dir === 'desc' ? header + ' desc' : header;
            sortBox.form.submit();
        }
    </script>
SCRIPT;
}

/**
 * Outputs JavaScript code for adjusting input values and updating query parameters.
 *
 * This function generates JavaScript code that provides two functionalities:
 * 1. `adjustValue`: Adjusts the value of a specified input field by a given delta and submits the form.
 * 2. `updateQueryParameter`: Updates a specific query parameter in the URL without reloading the page.
 *
 * These functions enable dynamic value adjustments and URL modifications without requiring
 * page reloads, which enhances user experience.
 *
 * @return void Outputs the embedded JavaScript for adjusting input values and managing query parameters.
 */
function render_move_script() {
    print <<<SCRIPT
    <script>
        function adjustValue(inputId, delta) {
            const input = document.getElementsByName(inputId)[0];
            if (input) {
                input.value = parseInt(input.value || 0) + delta;
                input.form.submit();
            }
        }

        function updateQueryParameter(oldParam, newKey, newValue) {
            // Parse the current URL
            const url = new URL(window.location.href);

            // Remove the old parameter
            url.searchParams.delete(oldParam);

            // Add the new parameter
            url.searchParams.set(newKey, newValue);

            // Update the URL without reloading the page
            window.location.href = url.toString();
        }
    </script>
SCRIPT;
}

?>
