<?php

/*=============================================
Adds the version of each script and style to its address, so the browser can keep
them for a year (docker/apache.conf) and still gets the new ones after an update
=============================================*/
function pos_version_assets(string $html): string
{
	$versioned = preg_replace_callback(
		'~(?<=src="|href=")/views/assets/[\w./-]+\.(?:js|css)(?=")~',
		function (array $match): string {
			$time = @filemtime(__DIR__ . "/.." . $match[0]);

			return $time === false ? $match[0] : $match[0] . "?v=" . $time;
		},
		$html
	);

	// Never an empty page because of this
	return $versioned ?? $html;
}
