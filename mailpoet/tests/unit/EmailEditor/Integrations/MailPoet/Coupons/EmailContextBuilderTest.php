<?php declare(strict_types = 1);

namespace unit\EmailEditor\Integrations\MailPoet\Coupons;

use MailPoet\EmailEditor\Integrations\MailPoet\Coupons\EmailContextBuilder;
use MailPoet\Entities\NewsletterEntity;
use MailPoet\Entities\ScheduledTaskEntity;
use MailPoet\Entities\SendingQueueEntity;
use MailPoet\Entities\SubscriberEntity;
use MailPoet\Newsletter\Sending\ScheduledTaskQueuedSubscriberRepository;
use MailPoet\Subscribers\SubscribersRepository;
use MailPoet\WP\Functions as WPFunctions;

class EmailContextBuilderTest extends \MailPoetUnitTest {
  public function testItMarksSingleRecipientAutomationAsRealSendWithoutValidRecipientEmail(): void {
    $builder = $this->makeBuilder('not-an-email');

    $context = $builder->build(
      $this->makeNewsletter(NewsletterEntity::TYPE_AUTOMATION),
      $this->makeSendingQueue(),
      false
    );

    verify($context['is_real_send'])->true();
    verify($context['is_preview'])->false();
    verify($context['is_single_recipient'])->true();
    verify($context['subscriber_count'])->equals(1);
    verify(isset($context['recipient_email']))->false();
  }

  public function testItAddsRecipientEmailForSingleRecipientAutomationWithValidRecipientEmail(): void {
    $builder = $this->makeBuilder('subscriber@example.com');

    $context = $builder->build(
      $this->makeNewsletter(NewsletterEntity::TYPE_AUTOMATION),
      $this->makeSendingQueue(),
      false
    );

    verify($context['recipient_email'])->equals('subscriber@example.com');
    verify($context['is_real_send'])->true();
    verify($context['is_single_recipient'])->true();
  }

  private function makeBuilder(string $recipientEmail): EmailContextBuilder {
    $queueRepository = $this->make(ScheduledTaskQueuedSubscriberRepository::class, [
      'countForTask' => 1,
      'getSubscriberIdsBatchForTask' => [123],
    ]);
    $subscriber = $this->make(SubscriberEntity::class, [
      'getEmail' => $recipientEmail,
    ]);
    $subscribersRepository = $this->make(SubscribersRepository::class, [
      'findOneById' => $subscriber,
    ]);

    return new EmailContextBuilder($this->makeWpFunctions(), $queueRepository, $subscribersRepository);
  }

  private function makeNewsletter(string $type): NewsletterEntity {
    return $this->make(NewsletterEntity::class, [
      'getId' => 1,
      'getType' => $type,
    ]);
  }

  private function makeSendingQueue(): SendingQueueEntity {
    $task = $this->make(ScheduledTaskEntity::class, [
      'getId' => 5,
    ]);

    return $this->make(SendingQueueEntity::class, [
      'getId' => 2,
      'getTask' => $task,
    ]);
  }

  private function makeWpFunctions(): WPFunctions {
    return $this->make(WPFunctions::class, [
      'isEmail' => function($email) {
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : false;
      },
    ]);
  }
}
