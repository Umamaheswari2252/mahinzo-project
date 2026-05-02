<?php
/**
 * BREADCRUMB COMPONENT
 * Displays navigation path: Home > Products > Category > Product
 */

function renderBreadcrumb($items = []) {
    if (empty($items)) {
        return '';
    }
    
    $html = '<nav class="breadcrumb-nav" aria-label="Breadcrumb">';
    $html .= '<ol class="breadcrumb">';
    
    // Always start with Home
    $html .= '<li class="breadcrumb-item">';
    $html .= '<a href="' . base_url('index.php') . '"><i class="fa-solid fa-house"></i> Home</a>';
    $html .= '</li>';
    
    // Add other items
    foreach ($items as $index => $item) {
        $isLast = ($index === count($items) - 1);
        $html .= '<li class="breadcrumb-item' . ($isLast ? ' active' : '') . '">';
        
        if ($isLast || empty($item['url'])) {
            // Last item or no URL - show as text
            $html .= '<span>' . htmlspecialchars($item['label']) . '</span>';
        } else {
            // Link
            $html .= '<a href="' . htmlspecialchars($item['url']) . '">' . htmlspecialchars($item['label']) . '</a>';
        }
        
        $html .= '</li>';
    }
    
    $html .= '</ol>';
    $html .= '</nav>';
    
    return $html;
}
?>
