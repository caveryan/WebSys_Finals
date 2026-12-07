<?php

function lazada_search_products($settings, $keyword, $page = 1)
{
    return array(
        'success' => false,
        'message' => 'Lazada integration is disabled.',
        'error_type' => 'disabled',
        'products' => array()
    );
}
