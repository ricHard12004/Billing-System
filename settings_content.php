<?php
// This file contains the content for the Settings page.
// This page should only be accessible to users with the 'admin' role.
// You would add forms and logic here for configuring system settings.

// Basic check (although homepage.php already handles access)
if (!isset($_SESSION['user_role']) || $_SESSION['user_role'] !== 'admin') {
    // Redirect or show an access denied message if somehow accessed directly
    echo '<h2>Access Denied</h2><p class="placeholder-content">You do not have permission to view this page.</p>';
    exit();
}

?>

<h2>System Settings</h2>

<div class="settings-section">
    <p>This page is for system administrators to configure various aspects of the billing system.</p>

    <h3>General Settings (Placeholder)</h3>
    <p>Configure business name, address, contact information, currency settings, etc.</p>
    <div class="placeholder-content">
        Example: Business Name Input Field, Currency Selector, Tax Rate Input.
    </div>

    <h3>User Management Settings (Placeholder)</h3>
    <p>Manage user roles, permissions, and accounts.</p>
    <div class="placeholder-content">
        Example: Link to User Management page, Role assignment options.
    </div>

    <h3>Invoice Settings (Placeholder)</h3>
    <p>Customize invoice templates, number sequencing, default terms, etc.</p>
     <div class="placeholder-content">
         Example: Invoice Prefix, Starting Number, Payment Terms dropdown.
     </div>

    <h3>Integration Settings (Placeholder)</h3>
    <p>Configure integrations with payment gateways (like GCash API details), email services, etc.</p>
     <div class="placeholder-content">
         Example: GCash API Keys Input, Email Server Settings.
     </div>

     <h3>Backup and Maintenance (Placeholder)</h3>
     <p>Options for database backups, system logs, etc.</p>
      <div class="placeholder-content">
          Example: Backup Button, View Logs Link.
      </div>

    <div class="placeholder-content" style="margin-top: 20px; padding: 15px; font-size: 0.9rem;">
         This is the Settings page content. You need to build the forms and backend logic to manage system configurations here.
    </div>
</div>