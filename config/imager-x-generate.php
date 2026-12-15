<?php

return [
    'fields' => [
        // 'image' => ['CardImageLarge', 'CardImageSmall', 'WrapperImage'],
        'backgroundImage' => ['FullImage'],
        'imageFader' => ['ImageFader'],
        // 'FeaturedImage' => ['ProductImage']
        // 'productImages' => ['ProductImage']
    ],
    'elements' => [
        [
            'elementType' =>  \craft\elements\Entry::class,
            'criteria' => [
                'section' => 'pages',
            ],
            'fields' => ['advertisements:oneAdd.image'],
            'transforms' => ['WrapperImage']
        ],
        [
            'elementType' =>  \craft\elements\Entry::class,
            'criteria' => [
                'section' => 'pages',
            ],
            'fields' => ['advertisements:twoAdds.linkOne', 'advertisements:twoAdds.linkTwo'],
            'transforms' => ['SplitAd']
        ],
        [
            'elementType' =>  \craft\elements\Entry::class,
            'criteria' => [
                'section' => 'techTopics',
            ],
            'fields' => ['featuredImage'],
            'transforms' => ['FeaturedImage', 'ArticleImage']
        ],
    ],
];
