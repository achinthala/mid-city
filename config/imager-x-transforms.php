<?php 

return [
    'FullImage' => [
        'displayName' => 'Full Screen Image',
        'transforms' => [
            ['width' => 700],
            ['width' => 900],
            ['width' => 1200],
            ['width' => 1800],
            ['width' => 2400],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'WrapperImage' => [
        'displayName' => 'Full Wrapper Image',
        'transforms' => [
            ['width' => 600],
            ['width' => 900],
            ['width' => 1200],
            ['width' => 1600],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'ImageFader' => [
        'displayName' => 'Image Fader',
        'transforms' => [
            ['width' => 600],
            ['width' => 900],
            ['width' => 1200],
            ['width' => 1600],
        ],
        'defaults' => [
            'ratio' => 4.25,
            'jpegQuality' => 70
        ],
    ],
    'ProductImage' => [
        'displayName' => 'Product Image',
        'transforms' => [
            ['width' => 150],
            ['width' => 300],
            ['width' => 600],
            ['width' => 900],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'FeaturedImage' => [
        'displayName' => 'Featured Image',
        'transforms' => [
            ['width' => 300],
            ['width' => 600],
            ['width' => 900],
        ],
        'defaults' => [
            'ratio' => 1.4,
            'jpegQuality' => 70
        ],
    ],
    'ArticleImage' => [
        'displayName' => 'Article display of featured image',
        'transforms' => [
            ['width' => 640],
            ['width' => 740],
            ['width' => 900],
            ['width' => 1200],
            ['width' => 1480],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'SplitAd' => [
        'displayName' => 'For images in side-by-side advertisements',
        'transforms' => [
            ['width' => 400],
            ['width' => 700],
            ['width' => 950],
            ['width' => 1200],
        ],
        'defaults' => [
            'ratio' => 2.5,
            'jpegQuality' => 70
        ],
    ],
    'Organization' => [
        'displayName' => 'For organization logos',
        'transforms' => [
            ['width' => 200],
            ['width' => 400],
            ['width' => 700],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'SplitViewImage' => [
        'displayName' => 'For images in split-column view - half width',
        'transforms' => [
            ['width' => 320],
            ['width' => 650],
            ['width' => 1000],
        ],
        'defaults' => [
            'jpegQuality' => 70
        ],
    ],
    'GalleryImage' => [
        'displayName' => 'Gallery Grid',
        'transforms' => [
            ['width' => 400],
            ['width' => 800],
        ],
        'defaults' => [
            'ratio' => 1,
            'jpegQuality' => 70
        ],
    ]
]

?>