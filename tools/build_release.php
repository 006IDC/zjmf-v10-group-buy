#!/usr/bin/env php
<?php

$root = dirname(__DIR__);
$slug = 'community_group_buy';
$files = require __DIR__ . '/release_files.php';

function releaseFail($message)
{
    fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
    exit(1);
}

if (!extension_loaded('zip')) {
    releaseFail('需要 PHP Zip 扩展');
}
$entry = (string) file_get_contents($root . '/CommunityGroupBuy.php');
if (preg_match("/['\"]version['\"]\s*=>\s*['\"]([0-9]+\.[0-9]+\.[0-9]+(?:-rc\.[0-9]+)?)['\"]/", $entry, $match) !== 1) {
    releaseFail('无法读取插件版本');
}
$version = $match[1];
$output = $argv[1] ?? ($root . '/dist/' . $slug . '_' . $version . '_v10_import.zip');
$outputDir = dirname($output);
if (!is_dir($outputDir) && !mkdir($outputDir, 0755, true) && !is_dir($outputDir)) {
    releaseFail('无法创建输出目录');
}

$expected = [];
foreach ($files as $relative) {
    if (!preg_match('#^[A-Za-z0-9._/-]+$#', $relative) || strpos($relative, '..') !== false) {
        releaseFail('运行时清单含不安全路径：' . $relative);
    }
    $path = $root . '/' . $relative;
    if (!is_file($path) || is_link($path)) {
        releaseFail('运行时文件缺失或为符号链接：' . $relative);
    }
    $expected['addon/' . $slug . '/' . $relative] = hash_file('sha256', $path);
}
ksort($expected, SORT_STRING);

// Normalize ZIP metadata so the tagged build matches the tested installer.
putenv('TZ=UTC');
$meta = json_decode(file_get_contents($root . '/docs/RELEASE-ASSETS.json'), true, 512, JSON_THROW_ON_ERROR);
$mtime = (new DateTimeImmutable($meta['archive_time_utc']))->getTimestamp();
$staged = [];
$zip = new ZipArchive();
if ($zip->open($output, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    releaseFail('无法创建发布包');
}
try {
    foreach ($files as $relative) {
        $member = 'addon/' . $slug . '/' . $relative;
        $path = $root . '/' . $relative;
    // Older PHP ZIP extensions can only inherit timestamps from a file.
    if (!method_exists($zip, 'setMtimeName')) {
        $staged[] = $tmp = tmpfile();
        $path = stream_get_meta_data($tmp)['uri'];
        if (!copy($root . '/' . $relative, $path) || !touch($path, $mtime)) {
            throw new RuntimeException('Cannot stage ' . $relative);
        }
    }
    if (!$zip->addFile($path, $member)) {
            releaseFail('无法写入：' . $relative);
        }
        if (method_exists($zip, 'setMtimeName') && !$zip->setMtimeName($member, $mtime)) {
            releaseFail('无法设置发布时间：' . $relative);
        }
        if (!$zip->setExternalAttributesName($member, ZipArchive::OPSYS_UNIX, 0100644 << 16)
            || !$zip->setCompressionName($member, ZipArchive::CM_STORE)) {
            releaseFail('无法设置发布元数据：' . $relative);
        }
    }
    $index = 'addon/community_group_buy/v10-manifest.json';
    $body = json_encode(['version' => $version, 'files' => $expected], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    $tmp = tmpfile();
    $path = stream_get_meta_data($tmp)['uri'];
    if (fwrite($tmp, $body) !== strlen($body) || !fflush($tmp) || !touch($path, $mtime)
        || !$zip->addFile($path, $index)
        || !$zip->setExternalAttributesName($index, ZipArchive::OPSYS_UNIX, 0100644 << 16)
        || !$zip->setCompressionName($index, ZipArchive::CM_STORE)) {
        throw new RuntimeException('Cannot add offline manifest');
    }
    $expected[$index] = hash('sha256', $body);
    ksort($expected, SORT_STRING);
} finally {
    $zip->close();
}

$zip = new ZipArchive();
if ($zip->open($output) !== true) {
    releaseFail('无法重新打开发布包');
}
$actual = [];
try {
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $name = (string) $zip->getNameIndex($i);
        if ($name === '' || substr($name, -1) === '/') {
            continue;
        }
        if (strpos($name, 'addon/' . $slug . '/') !== 0 || strpos($name, '../') !== false) {
            releaseFail('发布包路径越界：' . $name);
        }
        $actual[$name] = hash('sha256', (string) $zip->getFromIndex($i));
    }
} finally {
    $zip->close();
}
ksort($actual, SORT_STRING);
if ($actual !== $expected) {
    releaseFail('发布包内容与运行时清单不一致');
}

echo json_encode([
    'status' => 'OK',
    'version' => $version,
    'runtime_files' => count($actual),
    'path' => realpath($output),
    'sha256' => hash_file('sha256', $output),
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL;
