<?php

declare(strict_types=1);

namespace Drupal\fleetgoa\Controller;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Database\Connection;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\PageCache\ResponsePolicy\KillSwitch;
use Drupal\Core\State\StateInterface;
use Symfony\Component\HttpFoundation\JsonResponse;

/**
 * GET /health for uptime monitors and load balancers.
 *
 * Says only whether each part works, never versions or paths. "down" (HTTP
 * 503) means the site cannot serve pages; "degraded" (HTTP 200) means it can,
 * but something needs attention, such as cron not having run.
 */
final class HealthController implements ContainerInjectionInterface {

  use AutowireTrait;

  /**
   * Cron is expected at least hourly; after this long it is reported.
   */
  public const CRON_STALE_AFTER = 3 * 3600;

  public function __construct(
    private readonly Connection $database,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly FileSystemInterface $fileSystem,
    private readonly KillSwitch $pageCacheKillSwitch,
  ) {}

  /**
   * Reports whether the site can serve pages.
   */
  public function __invoke(): JsonResponse {
    $this->pageCacheKillSwitch->trigger();
    $checks = [
      'database' => $this->checkDatabase(),
      'cron' => $this->checkCron(),
      'files' => $this->checkFiles(),
    ];

    $status = 'ok';
    if (!$checks['database']['ok']) {
      $status = 'down';
    }
    elseif (in_array(FALSE, array_column($checks, 'ok'), TRUE)) {
      $status = 'degraded';
    }

    $response = new JsonResponse(['status' => $status, 'checks' => $checks], $status === 'down' ? 503 : 200);
    $response->headers->set('Cache-Control', 'no-store');
    return $response;
  }

  /**
   * Checks that the database answers a trivial query.
   *
   * @return array{ok: bool, ms?: float, last_run_minutes_ago?: int|null}
   *   Whether the check passed, with any figures worth showing.
   */
  private function checkDatabase(): array {
    $start = hrtime(TRUE);
    try {
      $this->database->query('SELECT 1')->fetchField();
      return ['ok' => TRUE, 'ms' => round((hrtime(TRUE) - $start) / 1e6, 1)];
    }
    catch (\Throwable) {
      return ['ok' => FALSE];
    }
  }

  /**
   * Checks how long ago cron last ran.
   *
   * @return array{ok: bool, ms?: float, last_run_minutes_ago?: int|null}
   *   Whether the check passed, with any figures worth showing.
   */
  private function checkCron(): array {
    $last = (int) $this->state->get('system.cron_last', 0);
    if ($last === 0) {
      return ['ok' => FALSE, 'last_run_minutes_ago' => NULL];
    }
    $age = $this->time->getRequestTime() - $last;
    return ['ok' => $age <= self::CRON_STALE_AFTER, 'last_run_minutes_ago' => intdiv($age, 60)];
  }

  /**
   * Checks that the public files directory is writable.
   *
   * @return array{ok: bool, ms?: float, last_run_minutes_ago?: int|null}
   *   Whether the check passed, with any figures worth showing.
   */
  private function checkFiles(): array {
    $path = $this->fileSystem->realpath('public://');
    return ['ok' => $path !== FALSE && is_dir($path) && is_writable($path)];
  }

}
