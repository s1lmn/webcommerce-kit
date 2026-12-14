<?php
/**
 * Original vector-like product illustrations rendered with GD.
 * The 2048px monitor is an intentional, measurable image-sizing fault in the lab.
 */
defined( 'WCK_DEMO' ) && WCK_DEMO || exit;

function nord_illustration( string $kind ): int {
	$present = get_option( 'nord_drawing_' . $kind );
	if ( $present && wp_attachment_is_image( $present ) ) {
		return $present;
	}
	$size = 'monitor' === $kind ? 2048 : 960;
	$image = imagecreatetruecolor( $size, $size );
	$scale = $size / 1000;
	$s = static fn( $value ) => (int) round( $scale * $value );
	$color = static fn( $hex ) => hexdec( $hex );
	$box = static function ( $x, $y, $width, $height, $r, $hex ) use ( $image, $s, $color ) {
		$c = $color( $hex );
		imagefilledrectangle( $image, $s( $x + $r ), $s( $y ), $s( $x + $width - $r ), $s( $y + $height ), $c );
		imagefilledrectangle( $image, $s( $x ), $s( $y + $r ), $s( $x + $width ), $s( $y + $height - $r ), $c );
		foreach ( array( $x + $r, $x + $width - $r ) as $cx ) {
			foreach ( array( $y + $r, $y + $height - $r ) as $cy ) {
				imagefilledellipse( $image, $s( $cx ), $s( $cy ), $s( 2 * $r ), $s( 2 * $r ), $c );
			}
		}
	};
	$oval = static fn( $x, $y, $w, $h, $hex ) => imagefilledellipse( $image, $s( $x ), $s( $y ), $s( $w ), $s( $h ), $color( $hex ) );
	$line = static function ( $x, $y, $a, $b, $width, $hex ) use ( $image, $s, $color ) {
		imagesetthickness( $image, $s( $width ) );
		imageline( $image, $s( $x ), $s( $y ), $s( $a ), $s( $b ), $color( $hex ) );
	};
	$bg = array( 'monitor' => 'e8edef', 'lamp' => 'f5e9d5', 'chair' => 'e6eddc' )[ $kind ];
	imagefill( $image, 0, 0, $color( $bg ) );
	if ( 'monitor' === $kind ) {
		$oval( 500, 800, 540, 54, 'd3dcde' );
		$box( 445, 617, 110, 158, 8, '758389' );
		$box( 455, 642, 90, 155, 8, 'bbc7cc' );
		$box( 330, 767, 340, 32, 14, '87979e' );
		$box( 335, 763, 330, 21, 10, 'd6dfe2' );
		$box( 96, 181, 808, 488, 30, '596568' );
		$box( 96, 175, 808, 484, 30, '16272c' );
		$box( 112, 191, 776, 433, 18, '183992' );
		for ( $x = 115; $x <= 885; $x += 2 ) {
			$height = 390 + 108 * sin( $x / 132 ) + 32 * cos( $x / 67 );
			$line( $x, $height, $x, 615, 3, '2570ce' );
			$line( $x, $height + 52, $x, 615, 3, '49a7e8' );
			$line( $x, min( 618, 543 + 64 * cos( $x / 140 ) ), $x, 615, 3, '9dd2e4' );
		}
		$oval( 605, 306, 128, 128, 'ffbd4f' );
		$oval( 500, 642, 9, 9, '82bdc1' );
	} elseif ( 'lamp' === $kind ) {
		$oval( 493, 813, 507, 66, 'e2d2b6' );
		$box( 330, 755, 335, 57, 26, 'a55221' );
		$oval( 497, 764, 321, 45, 'dc7139' );
		$line( 496, 765, 697, 389, 31, '7c3924' );
		$line( 460, 746, 661, 372, 21, 'd66026' );
		$line( 675, 370, 450, 229, 37, 'b54d1c' );
		$line( 690, 347, 463, 205, 19, 'e97a31' );
		$oval( 681, 367, 81, 81, '983e29' );
		$oval( 681, 367, 52, 52, 'eb7836' );
		$box( 391, 177, 89, 97, 17, 'c75522' );
		$oval( 435, 382, 387, 345, 'ed7937' );
		imagefilledrectangle( $image, $s( 220 ), $s( 384 ), $s( 633 ), $s( 581 ), $color( $bg ) );
		$line( 496, 765, 697, 389, 31, '7c3924' );
		$line( 460, 746, 661, 372, 21, 'd66026' );
		$oval( 681, 367, 81, 81, '983e29' );
		$oval( 681, 367, 52, 52, 'eb7836' );
		$oval( 435, 384, 389, 64, 'a83a16' );
		$oval( 435, 384, 357, 47, 'ffea91' );
		$oval( 435, 386, 93, 80, 'fffae7' );
	} else {
		$oval( 503, 844, 571, 54, 'd3dfc6' );
		$box( 464, 599, 72, 183, 20, '313f3a' );
		foreach ( array( 272, 405, 595, 728 ) as $x ) {
			$line( 500, 748, $x, 803, 26, '304035' );
			$oval( $x, 821, 58, 58, '17261f' );
			$oval( $x, 821, 21, 21, '61705f' );
		}
		$box( 305, 146, 390, 402, 82, '1b342e' );
		$box( 324, 153, 352, 365, 72, '3c6853' );
		for ( $y = 206; $y < 465; $y += 13 ) {
			$line( 346, $y, 655, $y, 3, '45745c' );
		}
		$box( 341, 431, 318, 89, 42, '294f40' );
		foreach ( array( 248, 728 ) as $x ) {
			$box( $x, 442, 25, 134, 10, '1a2c25' );
			$box( $x - 40, 419, 105, 39, 18, '293e32' );
		}
		$box( 242, 541, 516, 104, 46, '16372c' );
		$box( 241, 514, 518, 86, 42, '548769' );
	}
	ob_start();
	imagejpeg( $image, null, 96 );
	$bytes = ob_get_clean();
	$file = wp_upload_bits( 'nord-' . $kind . '.jpg', null, $bytes );
	if ( $file['error'] ) {
		throw new RuntimeException( 'Could not write demo image' );
	}
	$id = wp_insert_attachment( array( 'post_mime_type' => 'image/jpeg', 'post_title' => 'Nord · ' . $kind, 'post_status' => 'inherit' ), $file['file'] );
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $file['file'] ) );
	update_post_meta( $id, '_wp_attachment_image_alt', array( 'monitor' => 'Монитор с синим экраном', 'lamp' => 'Оранжевая лампа', 'chair' => 'Зелёное кресло' )[ $kind ] );
	update_option( 'nord_drawing_' . $kind, $id );
	return $id;
}
