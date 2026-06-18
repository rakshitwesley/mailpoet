<?php declare(strict_types = 1);

namespace MailPoet\Migrations\App;

use MailPoet\Entities\ScheduledTaskEntity;
use MailPoet\Entities\ScheduledTaskQueuedSubscriberEntity;
use MailPoet\Entities\ScheduledTaskSubscriberEntity;
use MailPoet\Mailer\MigrationSendingPauser;
use MailPoet\Migrator\AppMigration;
use MailPoetVendor\Doctrine\DBAL\ParameterType;

/**
 * Backfills the new queue table for in-flight sending tasks.
 *
 * Sending now reads pending recipients from `scheduled_task_queued_subscribers`
 * instead of `scheduled_task_subscribers`. Existing not-yet-completed sending
 * tasks still have their pending (`processed = 0`) rows in the old table, so we
 * copy those into the queue and delete them from the log (copy-then-delete keeps
 * a uniform model: pending only in the queue, processed only in the log).
 *
 * Scoped to not-completed sending tasks (found via the small scheduled_tasks
 * table) so the copy is a PK-range per task, never a full scan of the log.
 *
 * Sending is paused for the duration via MigrationSendingPauser. resume() is
 * only reached on success: if this migration is interrupted it leaves sending
 * paused (with the user notice) and is retried on the next run — both the
 * INSERT IGNORE and the processed=0 DELETE are idempotent.
 */
class Migration_20260617_130000_App extends AppMigration {
  public function run(): void {
    $connection = $this->entityManager->getConnection();
    $logTable = $this->entityManager->getClassMetadata(ScheduledTaskSubscriberEntity::class)->getTableName();
    $queueTable = $this->entityManager->getClassMetadata(ScheduledTaskQueuedSubscriberEntity::class)->getTableName();
    $tasksTable = $this->entityManager->getClassMetadata(ScheduledTaskEntity::class)->getTableName();

    $taskIds = $connection->executeQuery(
      "SELECT `id` FROM {$tasksTable}
       WHERE `type` = :type
         AND (`status` IS NULL OR `status` != :completed)
         AND `deleted_at` IS NULL",
      [
        'type' => 'sending',
        'completed' => ScheduledTaskEntity::STATUS_COMPLETED,
      ],
      [
        'type' => ParameterType::STRING,
        'completed' => ParameterType::STRING,
      ]
    )->fetchFirstColumn();

    if (!$taskIds) {
      return;
    }

    /** @var MigrationSendingPauser $pauser */
    $pauser = $this->container->get(MigrationSendingPauser::class);
    /** @var int[] $taskIds */
    $taskIdsList = implode(',', array_map('intval', $taskIds));

    $pauser->pause();

    $connection->executeStatement(
      "INSERT IGNORE INTO {$queueTable} (task_id, subscriber_id, created_at)
       SELECT sts.`task_id`, sts.`subscriber_id`, sts.`created_at`
       FROM {$logTable} sts
       WHERE sts.`task_id` IN ({$taskIdsList})
         AND sts.`processed` = :unprocessed",
      ['unprocessed' => ScheduledTaskSubscriberEntity::STATUS_UNPROCESSED],
      ['unprocessed' => ParameterType::INTEGER]
    );

    $connection->executeStatement(
      "DELETE FROM {$logTable}
       WHERE `task_id` IN ({$taskIdsList})
         AND `processed` = :unprocessed",
      ['unprocessed' => ScheduledTaskSubscriberEntity::STATUS_UNPROCESSED],
      ['unprocessed' => ParameterType::INTEGER]
    );

    $pauser->resume();
  }
}
