<?php

declare(strict_types=1);

namespace Drupal\Tests\fleetgoa\Functional;

use Drupal\Tests\BrowserTestBase;
use PHPUnit\Framework\Attributes\Group;

/**
 * GET /health, as an uptime monitor sees it.
 */
#[Group('fleetgoa')]
final class HealthTest extends BrowserTestBase {

  /**
   * {@inheritdoc}
   */
  protected static $modules = ['fleetgoa'];

  /**
   * {@inheritdoc}
   */
  protected $defaultTheme = 'stark';

  /**
   * Tests that healthy after cron.
   */
  public function testHealthyAfterCron(): void {
    $this->container->get('cron')->run();
    $data = json_decode($this->drupalGet('/health'), TRUE, flags: JSON_THROW_ON_ERROR);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertStringContainsString('no-store', $this->getSession()->getResponseHeader('Cache-Control'));
    $this->assertSame('ok', $data['status']);
    $this->assertTrue($data['checks']['database']['ok']);
    $this->assertTrue($data['checks']['cron']['ok']);
  }

  /**
   * Tests that degraded when cron has not run.
   */
  public function testDegradedWhenCronHasNotRun(): void {
    $this->container->get('state')->delete('system.cron_last');
    $data = json_decode($this->drupalGet('/health'), TRUE, flags: JSON_THROW_ON_ERROR);

    $this->assertSession()->statusCodeEquals(200);
    $this->assertSame('degraded', $data['status']);
    $this->assertFalse($data['checks']['cron']['ok']);
  }

}
