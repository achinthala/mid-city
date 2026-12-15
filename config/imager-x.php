<?php

use craft\helpers\App;

return [
  'imagerUrl' => App::env('S3_BASE_URL') . '/' . App::env('S3_TRANSFORM_SUBFOLDER'),
  'storages' => ['aws'],
  'storageConfig' => [
    'aws'  => [
      'accessKey' => App::env('S3_ACCESS_KEY'),
      'secretAccessKey' => App::env('S3_SECRET_KEY'),
      'region' => App::env('S3_REGION'),
      'bucket' => App::env('S3_BUCKET'),
      'folder' => App::env('S3_TRANSFORM_SUBFOLDER'),
      'requestHeaders' => array(),
      'storageType' => 'standard',
      'disableACL' => true,
      'public' => false,
    ]
  ],

  'optimizerConfig' => [
    'jpegtran' => [
        'extensions' => ['jpg'],
        'path' => '/usr/bin/jpegtran',
        'optionString' => '-optimize -copy none -progressive',
    ],
    'optipng' => [
        'extensions' => ['png'],
        'path' => '/usr/bin/optipng',
        'optionString' => '-o5 -strip all',
    ],
    'gifsicle' => [
        'extensions' => ['gif'],
        'path' => '/usr/bin/gifsicle',
        'optionString' => '--optimize=3 --colors 128',
    ],
  ],
  'optimizers' => ['jpegtran', 'optipng', 'gifsicle'],
];