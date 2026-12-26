<?php
// An article from a database of drafts, with comments, a callout, a toggle, an embed and steps with pictures.
return array(
	'id'          => '7f3a9c21-5b0e-4d8f-a6c4-1e92d07b5a38',
	'title'       => 'How we cut our heating bill by a third',
	'url'         => 'https://notes.example.com/How-we-cut-our-heating-bill-7f3a9c215b0e4d8fa6c41e92d07b5a38',
	'updated'     => '2026-12-22T09:10:00Z',
	'version'     => '2026-12-22T09:10:00Z',
	'content'     => '<p>Last winter we paid €4,860 for gas. This winter it will be about €3,200. <strong>Here is what worked</strong>, and what did not.</p>'
		. '<aside><p>In short: seal the windows first. It is cheap, and you feel it the same day.</p></aside>'
		. '<h2><strong>Three steps</strong></h2>'
		. '<ol><li>Find the leaks with a candle.<figure><img data-file="img-1" alt="A candle in front of an old window"><figcaption>The flame moves where air comes in.</figcaption></figure></li><li>Close them with tape.</li><li>Check again after a week.</li></ol>'
		. '<h2>What people ask</h2><details><summary>Do I need my landlord?</summary><p>Not for tape. For new windows, yes.</p></details>'
		. '<h2>Next</h2><ul><li data-checked="true">Order the tape</li><li data-checked="false">Call Jonas</li></ul>'
		. '<figure data-embed="https://www.youtube.com/watch?v=dQw4w9WgXcQ"><figcaption>All three steps in four minutes</figcaption></figure>'
		. '<pre><code data-language="text">20 °C at day, 17 °C at night</code></pre>'
		. '<p>More in <a href="https://notes.example.com/Our-old-boiler-0a1b2c3d4e5f60718293a4b5c6d7e8f9">our old boiler</a>.</p>',
	'footnotes'   => array(),
	'files'       => array(
		array(
			'id'   => 'img-1',
			'url'  => null,
			'name' => 'candle.jpg',
			'type' => 'image/jpeg',
		),
	),
	'comments'    => array(
		array(
			'id'     => 'c1',
			'author' => 'Mara',
			'text'   => 'Is the number for this winter final?',
			'quote'  => 'about €3,200',
		),
		array(
			'id'   => 'c2',
			'text' => 'Ask Jonas first',
		),
	),
	'suggestions' => 1,
	'missing'     => array( array( 'what' => '2 drawings' ) ),
);
