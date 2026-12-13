<?php
$adminSidebarActive = (string) ($adminSidebarActive ?? '');

$adminSidebarIsActive = static function (string $key) use ($adminSidebarActive): string {
    return $adminSidebarActive === $key ? 'active' : '';
};
?>
<aside class="sidebar">
    <h3>Menu</h3>
    <ul>
        <li><a href="dashboard.php" class="<?php echo $adminSidebarIsActive('dashboard'); ?>">Dashboard</a></li>

        <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

        <li><strong style="padding: 10px 0; display: block; color: #667eea;">Events</strong></li>
        <li><a href="events-v2.php" class="<?php echo $adminSidebarIsActive('events'); ?>">Event List</a></li>

        <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

        <li><strong style="padding: 10px 0; display: block; color: #667eea;">Registrations</strong></li>
        <li><a href="event-registrations.php" class="<?php echo $adminSidebarIsActive('event_registrations'); ?>">All Event Registrations</a></li>
        <li><a href="registration-form.php" class="<?php echo $adminSidebarIsActive('registration_form'); ?>">Create Registration Form</a></li>

        <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

        <li><strong style="padding: 10px 0; display: block; color: #667eea;">Users</strong></li>
        <li><a href="faculty.php" class="<?php echo $adminSidebarIsActive('faculty'); ?>">Manage Faculty</a></li>
        <li><a href="faculty-involvement.php" class="<?php echo $adminSidebarIsActive('faculty_involvement'); ?>">Faculty Involvement</a></li>
        <li><a href="hod.php" class="<?php echo $adminSidebarIsActive('hod'); ?>">HOD List</a></li>
        <li><a href="students-list.php" class="<?php echo $adminSidebarIsActive('students'); ?>">All Students</a></li>

        <li><hr style="margin: 15px 0; border: none; border-top: 1px solid #ddd;"></li>

        <li><strong style="padding: 10px 0; display: block; color: #667eea;">Other</strong></li>
        <li><a href="judges-list.php" class="<?php echo $adminSidebarIsActive('judges'); ?>">Judges List</a></li>
        <li><a href="judgments.php" class="<?php echo $adminSidebarIsActive('judgments'); ?>">Judgment List</a></li>
        <li><a href="evaluation-results.php" class="<?php echo $adminSidebarIsActive('evaluation_results'); ?>">Evaluation Results</a></li>
        <li><a href="contact.php" class="<?php echo $adminSidebarIsActive('contact'); ?>">Contact Messages</a></li>
    </ul>
</aside>
