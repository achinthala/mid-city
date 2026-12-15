<?php
/**
 * Site URL Rules
 *
 * You can define custom site URL rules here, which Craft will check in addition
 * to any routes you’ve defined in Settings → Routes.
 *
 * See http://www.yiiframework.com/doc-2.0/guide-runtime-routing.html for more
 * info about URL rules.
 *
 * In addition to Yii’s supported syntaxes, Craft supports a shortcut syntax for
 * defining template routes:
 *
 *     'blog/archive/<year:\d{4}>' => ['template' => 'blog/_archive'],
 *
 * That example would match URIs such as `/blog/archive/2012`, and pass the
 * request along to the `blog/_archive` template, providing it a `year` variable
 * set to the value `2012`.
 */

return [
	'search' 	=> ['template' => 'pages/_search'],
	'tech-topics' 	=> ['template' => 'tech-topics/index'],
	'my-account' 	=> ['template' => 'pages/_my-account'],
	'my-account/invoice/<generationId:\d+>' 	=> ['template' => 'pages/_invoice'],
	'cart' 	=> ['template' => 'checkout/_cart'],
	'checkout' 	=> ['template' => 'checkout/_checkout'],
	'users/login' => ['template' => 'login'],
];
