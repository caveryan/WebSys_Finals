<?php

function admin_table_url($path, $parameters)
{
    $query = http_build_query($parameters);
    return url($path . ($query !== '' ? '?' . $query : ''));
}

function admin_sort_link($path, $label, $key, $currentSort, $currentDirection, $filters)
{
    $direction = $currentSort === $key && strtolower($currentDirection) === 'asc' ? 'desc' : 'asc';
    $parameters = $filters;
    $parameters['sort'] = $key;
    $parameters['direction'] = $direction;
    $parameters['page'] = 1;
    $indicator = $currentSort === $key
        ? (strtolower($currentDirection) === 'asc' ? ' ^' : ' v')
        : ' -';

    return '<a class="admin-sort-link" href="' . h(admin_table_url($path, $parameters)) . '">' .
        h($label) . '<span aria-hidden="true">' . h($indicator) . '</span></a>';
}

function admin_pagination_markup($path, $page, $pageSize, $totalRows, $filters)
{
    $pageCount = max(1, (int)ceil($totalRows / $pageSize));
    $start = $totalRows > 0 ? (($page - 1) * $pageSize) + 1 : 0;
    $end = min($totalRows, $page * $pageSize);
    $output = '<nav class="admin-pagination" aria-label="Table pagination">';
    $output .= '<p class="admin-pagination-summary">Showing <strong>' . number_format($start) . '-' .
        number_format($end) . '</strong> of <strong>' . number_format($totalRows) . '</strong></p>';
    $output .= '<div class="admin-pagination-controls">';

    if ($page > 1) {
        $parameters = $filters;
        $parameters['page'] = 1;
        $output .= '<a class="admin-page-link" href="' . h(admin_table_url($path, $parameters)) . '" aria-label="First page">First</a>';
        $parameters['page'] = $page - 1;
        $output .= '<a class="admin-page-link" href="' . h(admin_table_url($path, $parameters)) . '" aria-label="Previous page">Previous</a>';
    } else {
        $output .= '<span class="admin-page-link is-disabled" aria-disabled="true">First</span>';
        $output .= '<span class="admin-page-link is-disabled" aria-disabled="true">Previous</span>';
    }

    $output .= '<span class="admin-page-current" aria-current="page">Page ' . number_format($page) .
        ' of ' . number_format($pageCount) . '</span>';

    if ($page < $pageCount) {
        $parameters = $filters;
        $parameters['page'] = $page + 1;
        $output .= '<a class="admin-page-link" href="' . h(admin_table_url($path, $parameters)) . '" aria-label="Next page">Next</a>';
        $parameters['page'] = $pageCount;
        $output .= '<a class="admin-page-link" href="' . h(admin_table_url($path, $parameters)) . '" aria-label="Last page">Last</a>';
    } else {
        $output .= '<span class="admin-page-link is-disabled" aria-disabled="true">Next</span>';
        $output .= '<span class="admin-page-link is-disabled" aria-disabled="true">Last</span>';
    }

    $output .= '</div></nav>';
    return $output;
}
