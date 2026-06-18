<?php // phpcs:ignore SlevomatCodingStandard.TypeHints.DeclareStrictTypes.DeclareStrictTypesMissing

namespace MailPoet\Tasks\Subscribers;

use MailPoet\DI\ContainerWrapper;
use MailPoet\Newsletter\Sending\ScheduledTaskQueuedSubscriberRepository;
use MailPoet\Newsletter\Sending\ScheduledTaskSubscribersRepository;

/**
 * @implements \Iterator<null, array>
 */
class BatchIterator implements \Iterator, \Countable {
  // Where to read the pending subscribers from. Sending tasks read from the
  // queue table; bounce/confirmation tasks keep reading the legacy log table.
  const SOURCE_LOG = 'log';
  const SOURCE_QUEUE = 'queue';

  private $taskId;
  private $batchSize;
  private $lastProcessedId = 0;
  private $batchLastId;

  /** @var string */
  private $source;

  /** @var ScheduledTaskSubscribersRepository */
  private $scheduledTaskSubscribersRepository;

  /** @var ScheduledTaskQueuedSubscriberRepository */
  private $scheduledTaskQueuedSubscriberRepository;

  public function __construct(
    $taskId,
    $batchSize,
    string $source = self::SOURCE_LOG
  ) {
    if ($taskId <= 0) {
      throw new \Exception('Task ID must be greater than zero');
    } elseif ($batchSize <= 0) {
      throw new \Exception('Batch size must be greater than zero');
    }
    $this->taskId = (int)$taskId;
    $this->batchSize = (int)$batchSize;
    $this->source = $source;
    $this->scheduledTaskSubscribersRepository = ContainerWrapper::getInstance()->get(ScheduledTaskSubscribersRepository::class);
    $this->scheduledTaskQueuedSubscriberRepository = ContainerWrapper::getInstance()->get(ScheduledTaskQueuedSubscriberRepository::class);
  }

  public function rewind(): void {
    $this->lastProcessedId = 0;
  }

  /**
   * @return mixed - it's required for PHP8.1 to prevent using ReturnTypeWillChange that cause an error in PHPStan with PHP7
   */
  #[\ReturnTypeWillChange]
  public function current() {
    $subscribers = $this->source === self::SOURCE_QUEUE
      ? $this->scheduledTaskQueuedSubscriberRepository->getSubscriberIdsBatchForTask($this->taskId, $this->lastProcessedId, $this->batchSize)
      : $this->scheduledTaskSubscribersRepository->getSubscriberIdsBatchForTask($this->taskId, $this->lastProcessedId, $this->batchSize);
    $this->batchLastId = end($subscribers);
    return $subscribers;
  }

  /**
   * @return string|float|int|bool|null - it's required for PHP8.1 to prevent using ReturnTypeWillChange that cause an error in PHPStan with PHP7
   */
  #[\ReturnTypeWillChange]
  public function key() {
    return null;
  }

  public function next(): void {
    $this->lastProcessedId = $this->batchLastId;
  }

  public function valid(): bool {
    return $this->count() > 0;
  }

  public function count(): int {
    $count = $this->source === self::SOURCE_QUEUE
      ? $this->scheduledTaskQueuedSubscriberRepository->countSubscriberIdsBatchForTask($this->taskId, $this->lastProcessedId)
      : $this->scheduledTaskSubscribersRepository->countSubscriberIdsBatchForTask($this->taskId, $this->lastProcessedId);
    return max(0, $count);
  }
}
