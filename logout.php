<?php
/**
 * Sign-out handler.
 */

require_once __DIR__ . '/includes/auth.php';

start_session();

// Clear the authenticated session.
logout();

// Start a fresh session so the confirmation message survives the redirect,
// then send the user back to the sign-in page.
start_session();
session_regenerate_id(true);
set_flash('success', 'You have been signed out successfully.');
redirect('login.php');
