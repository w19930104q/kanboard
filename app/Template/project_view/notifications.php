<div class="page-header">
    <h2><?= t('Notifications') ?></h2>
</div>

<?php
    $eventTypes = isset($event_types) && is_array($event_types) ? $event_types : array();
    $eventValues = isset($event_values) && is_array($event_values) ? $event_values : array('notification_events' => array());
    $notificationTypes = isset($types) && is_array($types) ? $types : array();
    $notificationSettings = isset($notifications) && is_array($notifications) ? $notifications : array();
?>

<form method="post" action="<?= $this->url->href('ProjectViewController', 'updateNotifications', array('project_id' => $project['id'])) ?>" autocomplete="off">
    <?= $this->form->csrf() ?>

    <h4><?= t('In-site notification events:') ?></h4>
    <p class="form-help"><?= t('Only the selected event types create unread notifications for this project.') ?></p>
    <div class="form-checkbox-group">
        <?= $this->form->checkboxes('notification_events', $eventTypes, $eventValues) ?>
    </div>

    <?php if (! empty($notificationTypes)): ?>
        <hr>
        <h4><?= t('Notification methods:') ?></h4>
        <div class="form-checkbox-group">
            <?= $this->form->checkboxes('notification_types', $notificationTypes, $notificationSettings) ?>
        </div>
    <?php endif ?>

    <div class="form-actions">
        <button type="submit" class="btn btn-blue"><?= t('Save') ?></button>
        <?= t('or') ?>
        <?= $this->url->link(t('cancel'), 'ProjectViewController', 'show', array('project_id' => $project['id'])) ?>
    </div>
</form>
