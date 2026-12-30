<?php

require_once __DIR__ . '/../public/top_room_frames_helper.php';

$failed = [];

function trf_assert($cond, string $msg) {
    global $failed;
    if (!$cond) {
        $failed[] = $msg;
    }
}

$empty = top_room_frames_build_payload([
    ['rank' => 1, 'frame_url' => null],
    ['rank' => 2, 'frame_url' => ''],
    ['rank' => 3, 'frame_url' => null],
]);
trf_assert($empty['status'] === 'success', 'empty status');
trf_assert($empty['data']['frames'] === [], 'all-null rows must return frames []');

$partial = top_room_frames_build_payload([
    ['rank' => 1, 'frame_url' => 'https://swanstarvoice.online/uploads/top_room_frames/top1_abcd.svga'],
    ['rank' => 2, 'frame_url' => null],
    ['rank' => 3, 'frame_url' => 'uploads/top_room_frames/top3_abcd.png'],
]);
trf_assert(count($partial['data']['frames']) === 3, 'partial payload always sends 3 ranks');
trf_assert($partial['data']['frames'][0]['rank'] === 1, 'rank 1 present');
trf_assert($partial['data']['frames'][1]['frame_url'] === null, 'cleared rank stays null');
trf_assert($partial['data']['frames'][2]['frame_url'] === 'https://swanstarvoice.online/uploads/top_room_frames/top3_abcd.png', 'relative path becomes absolute https');

$tmpdir = sys_get_temp_dir();
$png = $tmpdir . '/trf_ok.png';
$im = imagecreatetruecolor(512, 512);
imagesavealpha($im, true);
$trans = imagecolorallocatealpha($im, 0, 0, 0, 127);
imagefill($im, 0, 0, $trans);
imagepng($im, $png);
imagedestroy($im);
$ok = top_room_frames_validate_file($png, 'frame.png', filesize($png));
trf_assert(!empty($ok['ok']), 'transparent 512 png should pass: ' . ($ok['message'] ?? ''));

$jpg = top_room_frames_validate_file($png, 'frame.jpg', filesize($png));
trf_assert(empty($jpg['ok']), 'jpg extension must be rejected');

$small = $tmpdir . '/trf_small.png';
$im = imagecreatetruecolor(200, 200);
imagesavealpha($im, true);
imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
imagepng($im, $small);
imagedestroy($im);
$badSize = top_room_frames_validate_file($small, 'small.png', filesize($small));
trf_assert(empty($badSize['ok']), '200px png must fail dimension check');

$opaque = $tmpdir . '/trf_opaque.png';
$im = imagecreatetruecolor(512, 512);
imagefill($im, 0, 0, imagecolorallocate($im, 255, 0, 0));
imagepng($im, $opaque);
imagedestroy($im);
$noAlpha = top_room_frames_validate_file($opaque, 'opaque.png', filesize($opaque));
trf_assert(empty($noAlpha['ok']), 'opaque png must fail transparency check');

$json = $tmpdir . '/trf_v1.svga';
file_put_contents($json, '{"movie":{"viewBox":{"width":512,"height":512}}}');
$v1 = top_room_frames_validate_file($json, 'old.svga', filesize($json));
trf_assert(empty($v1['ok']), 'SVGA 1.x JSON must be rejected');

@unlink($png);
@unlink($small);
@unlink($opaque);
@unlink($json);

if ($failed !== []) {
    fwrite(STDERR, "Top room frames test failures:\n- " . implode("\n- ", $failed) . "\n");
    exit(1);
}

echo "Top room frames tests passed.\n";
