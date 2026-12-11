<?php
    $unreadNotificationCount = (int) $this->user->getUnreadNotificationCount();
    $notificationLabel = $unreadNotificationCount > 0 ? t('Unread notifications') : t('My notifications');
?>
<span class="notification">
    <a
        class="js-modal-medium notification-bell"
        href="<?= $this->url->href('WebNotificationController', 'show', array('user_id' => $this->user->getId())) ?>"
        title="<?= $this->text->e($notificationLabel) ?>"
        aria-label="<?= $this->text->e($notificationLabel) ?>"
    >
        <i class="fa fa-bell fa-fw <?= $unreadNotificationCount > 0 ? 'web-notification-icon' : '' ?>" aria-hidden="true"></i>
        <?php if ($unreadNotificationCount > 0): ?>
            <span
                class="notification-unread-count notification-count unread-count badge"
                data-unread-count="<?= $unreadNotificationCount ?>"
                data-notification-count="<?= $unreadNotificationCount ?>"
            ><?= $unreadNotificationCount ?></span>
        <?php endif ?>
    </a>
</span>
