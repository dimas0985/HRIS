<?php
/**
 * Paycloud HRIS — Role-Based Access Control Middleware
 */

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/candidate_auth.php';

function guard_super_admin(): array
{
    return require_role(['super_admin']);
}

function guard_hrd(): array
{
    return require_role(['super_admin', 'staff_hrd']);
}

function guard_payroll(): array
{
    return require_role(['super_admin', 'finance']);
}

function guard_internal_any(): array
{
    return require_role(['super_admin', 'staff_hrd', 'finance']);
}

function guard_candidate(): array
{
    return require_candidate_login();
}
