<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

// Roles definitions
if (!defined('ROLE_SUPERADMIN')) {
    define('ROLE_SUPERADMIN', 'SUPERADMIN');
    define('ROLE_ADMIN', 'ADMIN');
    define('ROLE_MANAGER', 'MANAGER');
    define('ROLE_USER', 'USER');
}

/**
 * Check if current user has a specific permission
 */
function has_permission($permission) {
    $role = $_SESSION['role'] ?? ROLE_USER;
    if ($role === ROLE_SUPERADMIN) return true;

    // Mapping roles to permissions
    $perms = [
        ROLE_ADMIN => [
            'view_dashboard', 'manage_users', 'manage_machines', 'manage_locations',
            'manage_stock', 'manage_achats', 'manage_maintenance', 'view_maintenance', 'view_machines', 'view_stock',
            'view_all_site_data', 'edit_all', 'delete_all', 'add_fuel', 'add_compteur'
        ],
        ROLE_MANAGER => [
            'view_dashboard', 'manage_machines', 'manage_stock', 'manage_maintenance', 'view_maintenance', 'view_machines', 'view_stock',
            'view_all_site_data', 'edit_all', 'add_fuel', 'add_compteur'
        ],
        ROLE_USER => [
            'view_dashboard', 'view_machines', 'view_stock', 'view_maintenance',
            'add_fuel', 'add_compteur'
        ],
    ];

    return in_array($permission, $perms[$role] ?? []);
}

/**
 * Ensures the user has a specific permission or dies
 */
function require_permission($permission) {
    if (!has_permission($permission)) {
        http_response_code(403);
        die("<div style='font-family:sans-serif; text-align:center; margin-top:50px;'>
                <h2 style='color:#183A9A;'>SIGMAP - Accès Refusé</h2>
                <p>Vous n'avez pas les droits nécessaires pour effectuer cette action.</p>
                <p><b>Permission requise :</b> " . htmlspecialchars($permission) . "</p>
                <hr style='width:200px;'>
                <p><a href='site_dashboard.php' style='color:#183A9A; text-decoration:none; font-weight:bold;'>← Retour au tableau de bord</a></p>
             </div>");
    }
}

/**
 * Get SQL condition for data isolation
 * @param string $table_alias Alias of the table in the query
 * @param bool $force_location If true, forces isolation by location even for admins
 */
function get_isolation_sql($table_alias = '', $force_location = false) {
    if (($_SESSION['role'] ?? '') === ROLE_SUPERADMIN) return "1=1";

    $prefix = $table_alias ? $table_alias . '.' : '';
    $user_role = $_SESSION['role'] ?? ROLE_USER;
    $user_id = intval($_SESSION['user_id']);
    $location_id = intval($_SESSION['location_id'] ?? 0);

    // Site Admins see everything belonging to their account (multiple locations)
    if ($user_role === ROLE_ADMIN && !$force_location) {
        return "{$prefix}admin_id = $user_id";
    }

    // Regular users or managers restricted to a specific location
    if ($location_id > 0) {
        // If the table is 'locations', we match its ID
        if (strtolower($table_alias) === 'locations' || strtolower($table_alias) === 'l') {
            return "{$prefix}id = $location_id";
        }
        return "{$prefix}location_id = $location_id";
    }

    // Default fallback to prevent data leakage: match by user_id if nothing else works
    return "{$prefix}admin_id = $user_id";
}
?>
