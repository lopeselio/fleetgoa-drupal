<?php

/**
 * @file
 * Adds a demo fleet: drush php:script scripts/seed.php.
 *
 * Safe to run again: cars that already exist (by title) are left alone,
 * apart from filling in a missing booking site slug.
 * Photos are drawn with GD so the repository carries no stock images.
 */

use Drupal\Core\File\FileSystemInterface;
use Drupal\node\Entity\Node;

$fleet = [
  [
    'Vintage Rolls-Royce Silver Wraith', 45000, 4, ['wedding', 'photoshoot'], [233, 226, 212],
    'A 1950s classic in ivory, with a chauffeur in livery. The car most couples choose for the arrival.',
  ],
  [
    'Mercedes-Benz S-Class', 18000, 4, ['wedding', 'reception', 'airport'], [40, 44, 52],
    'Quiet, air-conditioned and roomy in the back, for the couple or the families on the day.',
  ],
  [
    'BMW 7 Series', 16000, 5, ['wedding', 'reception'], [22, 22, 26],
    'A long-wheelbase saloon in black, dressed with flowers on request.',
  ],
  [
    'Jaguar XF', 12000, 4, ['reception', 'photoshoot'], [96, 16, 28],
    'A dark red saloon that photographs well at sunset on the beach roads.',
  ],
  [
    'Heritage Ambassador', 6000, 4, ['wedding', 'photoshoot'], [245, 245, 240],
    'The white Ambassador, restored, for couples who want something nostalgic.',
  ],
  [
    'Toyota Innova Crysta', 4500, 7, ['airport', 'reception'], [180, 182, 186],
    'Seven seats for guests and family, between the venue, hotels and the airport.',
  ],
];

// Cars that are also on the booking site's demo fleet, by their slug there
// (its seed builds each slug from the car's name and colour).
$booking_slugs = [
  'Mercedes-Benz S-Class' => 'mercedes-benz-s-class-white',
  'BMW 7 Series' => 'bmw-7-series-black',
];

$storage = \Drupal::entityTypeManager()->getStorage('node');
$fs = \Drupal::service('file.repository');
$dir = 'public://cars';
\Drupal::service('file_system')->prepareDirectory($dir, FileSystemInterface::CREATE_DIRECTORY);

foreach ($fleet as [$title, $rate, $seats, $occasions, $rgb, $about]) {
  $slug = $booking_slugs[$title] ?? NULL;
  $existing = $storage->loadByProperties(['type' => 'car', 'title' => $title]);
  if ($existing) {
    $car = reset($existing);
    if ($slug && $car->get('field_booking_slug')->isEmpty()) {
      $car->set('field_booking_slug', $slug)->save();
      echo "linked: $title -> $slug\n";
    }
    else {
      echo "exists: $title\n";
    }
    continue;
  }
  $file = $fs->writeData(draw_car($rgb), "$dir/" . \Drupal::service('transliteration')->transliterate(strtolower(str_replace(' ', '-', $title))) . '.png');
  Node::create([
    'type' => 'car',
    'title' => $title,
    'status' => 1,
    'field_daily_rate' => $rate,
    'field_seats' => $seats,
    'field_occasions' => $occasions,
    'field_description' => ['value' => "<p>$about</p>", 'format' => 'basic_html'],
    'field_photo' => ['target_id' => $file->id(), 'alt' => "Illustration of the $title"],
    'field_booking_slug' => $slug,
  ])->save();
  echo "added: $title\n";
}

/**
 * A simple side-on car on a soft gradient, as PNG bytes.
 */
function draw_car(array $rgb): string {
  [$w, $h] = [1600, 900];
  $im = imagecreatetruecolor($w, $h);
  for ($y = 0; $y < $h; $y++) {
    $t = $y / $h;
    $c = imagecolorallocate($im, (int) (251 - 40 * $t), (int) (244 - 50 * $t), (int) (232 - 70 * $t));
    imageline($im, 0, $y, $w, $y, $c);
  }
  $body = imagecolorallocate($im, ...$rgb);
  $dark = imagecolorallocate($im, 30, 30, 32);
  $glass = imagecolorallocate($im, 150, 175, 195);
  imagefilledellipse($im, 800, 735, 1250, 60, imagecolorallocatealpha($im, 0, 0, 0, 90));
  imagefilledpolygon($im, [260, 640, 300, 520, 560, 500, 700, 380, 1060, 380, 1200, 500, 1360, 530, 1380, 640], $body);
  imagefilledpolygon($im, [600, 500, 720, 405, 870, 405, 870, 500], $glass);
  imagefilledpolygon($im, [900, 500, 900, 405, 1045, 405, 1150, 500], $glass);
  foreach ([480, 1150] as $x) {
    imagefilledellipse($im, $x, 650, 190, 190, $dark);
    imagefilledellipse($im, $x, 650, 90, 90, imagecolorallocate($im, 200, 200, 205));
  }
  ob_start();
  imagepng($im, NULL, 9);
  return ob_get_clean();
}
