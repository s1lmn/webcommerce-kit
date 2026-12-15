<?php
/**
 * Native wp-admin workspace: one guarded POST controller and read-only views.
 *
 * @package WebCommerceKit
 */
namespace WCK;

defined( 'ABSPATH' ) || exit;

final class Admin {
	private const VIEW   = 'wck_view';
	private const MANAGE = 'wck_manage';
	private const CONFIG = 'wck_config';

	private static function label( string $state ): string {
		return match ( $state ) {
			'preview' => text( 'Предпросмотр', 'Preview' ),
			'ready' => text( 'Проверено', 'Ready' ),
			'running' => text( 'В работе', 'Running' ),
			'done' => text( 'Завершён', 'Done' ),
			'partial' => text( 'Есть ошибки', 'Partial' ),
			'cancelled' => text( 'Отменён', 'Cancelled' ),
			'paused' => text( 'На паузе', 'Paused' ),
			default => $state,
		};
	}

	private static function sections(): array {
		return array(
			'wck'         => array( text( 'Обзор', 'Overview' ), self::VIEW ),
			'wck-import'  => array( text( 'Импорт', 'Import' ), self::VIEW ),
			'wck-export'  => array( text( 'Выгрузка', 'Export feeds' ), self::MANAGE ),
			'wck-pricing' => array( text( 'Цены B2B', 'B2B pricing' ), self::CONFIG ),
			'wck-connect' => array( text( 'Интеграции', 'Integrations' ), self::VIEW ),
			'wck-audit'   => array( text( 'Диагностика', 'Health' ), self::VIEW ),
			'wck-logs'    => array( text( 'Журнал', 'Logs' ), self::VIEW ),
		);
	}

	public static function register(): void {
		add_action(
			'admin_menu',
			static function () {
				add_menu_page( 'WebCommerce Kit', 'WebCommerce', self::VIEW, 'wck', array( self::class, 'page' ), 'dashicons-products', 56 );
				foreach ( self::sections() as $slug => $section ) {
					add_submenu_page( 'wck', $section[0], $section[0], $section[1], $slug, array( self::class, 'page' ) );
				}
			}
		);
		add_action(
			'admin_enqueue_scripts',
			static function ( $hook ) {
				if ( str_contains( $hook, '_page_wck' ) ) {
					wp_enqueue_style( 'wck-admin', plugins_url( 'assets/admin.css', FILE_PATH ), array(), VERSION );
					wp_enqueue_script( 'wck-admin', plugins_url( 'assets/admin.js', FILE_PATH ), array(), VERSION, true );
					wp_localize_script(
						'wck-admin',
						'wckSettings',
						array(
							'nonce'   => wp_create_nonce( 'wp_rest' ),
							'confirm' => text( 'Подтвердить действие?', 'Confirm this action?' ),
							'error'   => text( 'Нет связи. Обновите страницу.', 'Disconnected. Refresh the page.' ),
						)
					);
				}
			}
		);
		add_action( 'admin_post_wck_submit', array( self::class, 'submit' ) );
	}

	private static function url( string $page, int $run = 0 ): string {
		$params = array( 'page' => $page );
		if ( $run ) {
			$params['run'] = $run;
		}
		return add_query_arg( $params, admin_url( 'admin.php' ) );
	}

	/** Only called from submit(), after a per-command, per-user nonce check. */
	private static function input( string $name, string $fallback = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Guarded by submit().
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_text_field( wp_unslash( $_POST[ $name ] ) ) : $fallback;
	}

	private static function download( string $filename, string $data ): void {
		nocache_headers();
		header( 'Content-Type: ' . ( str_ends_with( $filename, '.csv' ) ? 'text/csv' : 'application/xml' ) . '; charset=UTF-8' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV and XML have their own escaping, never rendered as HTML.
		echo $data;
		exit;
	}

	public static function submit(): void {
		$command     = self::input( 'command' );
		$permissions = array(
			'preview'  => self::MANAGE,
			'start'    => self::MANAGE,
			'pause'    => self::MANAGE,
			'cancel'   => self::MANAGE,
			'erase'    => self::MANAGE,
			'errors'   => self::MANAGE,
			'export'   => self::MANAGE,
			'settings' => self::CONFIG,
			'assign'   => self::CONFIG,
			'rule'     => self::CONFIG,
			'remove'   => self::CONFIG,
			'dispatch' => self::CONFIG,
			'probe'    => self::CONFIG,
			'dry'      => self::CONFIG,
			'apply'    => self::CONFIG,
			'reset'    => self::CONFIG,
		);
		if ( ! isset( $permissions[ $command ] ) || ! current_user_can( $permissions[ $command ] ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'wck_' . $command );
		if ( ! Store::rate_limit( 'admin_' . $command, 'preview' === $command ? 8 : 40 ) ) {
			wp_die( 'Rate limit', '', array( 'response' => 429 ) );
		}
		$run     = absint( self::input( 'run' ) );
		$page    = 'wck-import';
		$message = 'ok';
		try {
			switch ( $command ) {
				case 'preview':
					$source = self::input( 'url' );
					if ( '' !== $source ) {
						$format = strtolower( pathinfo( $source, PATHINFO_EXTENSION ) );
						$data   = Feed::remote( $source );
					} else {
						if ( ! isset( $_FILES['feed']['tmp_name'], $_FILES['feed']['error'], $_FILES['feed']['size'], $_FILES['feed']['name'] ) || UPLOAD_ERR_OK !== $_FILES['feed']['error'] || $_FILES['feed']['size'] > Feed::MAX_BYTES ) {
							throw new \InvalidArgumentException( 'invalid_file' );
						}
						$tmp = sanitize_text_field( $_FILES['feed']['tmp_name'] );
						if ( ! is_uploaded_file( $tmp ) ) {
							throw new \InvalidArgumentException( 'invalid_file' );
						}
						$format = strtolower( pathinfo( sanitize_file_name( $_FILES['feed']['name'] ), PATHINFO_EXTENSION ) );
						$data   = file_get_contents( $tmp, false, null, 0, Feed::MAX_BYTES + 1 );
					}
					$map = array();
					foreach ( Feed::FIELDS as $field ) {
						$column = self::input( 'map_' . $field );
						if ( '' !== $column && $column !== $field ) {
							$map[ $field ] = $column;
						}
					}
					$run     = Catalog::stage( $data, $format, $map );
					$message = 'preview';
					break;
				case 'start':
				case 'pause':
				case 'cancel':
				case 'erase':
					Catalog::control( $run, $command );
					if ( 'erase' === $command ) {
						$run = 0;
					}
					break;
				case 'errors':
					self::download( 'errors.csv', Feed::csv( array( 'record', 'sku', 'reason' ), Catalog::rows( $run, true ) ) );
					break;
				case 'export':
					$page     = 'wck-export';
					$format   = self::input( 'format' );
					$products = preg_split( '/[\s,;]+/', self::input( 'skus' ), -1, PREG_SPLIT_NO_EMPTY );
					self::download( 'catalog.' . $format, Catalog::export( $products, $format ) );
					break;
				case 'settings':
					$page = 'wck';
					update_option( 'wck_batch_size', max( 1, min( 40, absint( self::input( 'size' ) ) ) ) );
					$role = get_role( 'wck_operator' );
					if ( 'yes' === self::input( 'operator' ) ) {
						$role->add_cap( self::MANAGE );
					} else {
						$role->remove_cap( self::MANAGE );
					}
					Store::event( 'settings', 'saved' );
					break;
				case 'rule':
					$page = 'wck-pricing';
					Pricing::set( self::input( 'tier' ), self::input( 'sku' ), self::input( 'fixed' ), self::input( 'percent' ), (int) self::input( 'minimum' ) );
					break;
				case 'remove':
					$page = 'wck-pricing';
					Pricing::remove( absint( self::input( 'rule_id' ) ) );
					break;
				case 'assign':
					$page = 'wck-pricing';
					Pricing::assign( absint( self::input( 'customer' ) ), self::input( 'tier' ) );
					break;
				case 'dispatch':
					$page = 'wck-connect';
					Webhook::enqueue_product( self::input( 'sku' ), self::input( 'request_id' ) );
					break;
				case 'probe':
					$page  = 'wck-audit';
					$start = hrtime( true );
					wc_get_products(
						array(
							'limit'  => 40,
							'status' => 'publish',
						)
					);
					Store::event( 'probe', 'sample', (int) round( ( hrtime( true ) - $start ) / 1000000 ) );
					break;
				case 'dry':
					$page = 'wck-audit';
					Diagnostics::preview( self::input( 'size' ) );
					$message = 'preview';
					break;
				case 'apply':
					$page = 'wck-audit';
					Diagnostics::apply( self::input( 'token' ) );
					break;
				case 'reset':
					$page = 'wck-audit';
					Diagnostics::reset();
					break;
			}
		} catch ( \Throwable $failure ) {
			$message = $failure instanceof \InvalidArgumentException ? sanitize_key( $failure->getMessage() ) : 'processing_error';
			Store::event( 'admin', 'rejected' );
		}
		wp_safe_redirect( add_query_arg( 'notice', $message, self::url( $page, $run ) ), 303 );
		exit;
	}

	private static function form( string $command, array $values = array() ): void {
		echo '<form method="post" class="wck-form" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"';
		if ( 'preview' === $command ) {
			echo ' enctype="multipart/form-data"';
		}
		if ( in_array( $command, array( 'cancel', 'erase', 'remove', 'apply', 'reset', 'dispatch' ), true ) ) {
			echo ' data-confirm="1"';
		}
		echo '>';
		wp_nonce_field( 'wck_' . $command, '_wpnonce', false );
		foreach ( array_merge(
			array(
				'action'  => 'wck_submit',
				'command' => $command,
			),
			$values
		) as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
	}

	private static function button( string $title, bool $secondary = false ): void {
		echo '<button type="submit" class="wck-button ' . ( $secondary ? 'light' : '' ) . '">' . esc_html( $title ) . '</button></form>';
	}

	private static function card( string $title, string $hint = '' ): void {
		echo '<section class="wck-card"><h2>' . esc_html( $title ) . '</h2>';
		if ( $hint ) {
			echo '<p class="muted">' . esc_html( $hint ) . '</p>';
		}
	}

	private static function grid( array $headers, array $rows ): void {
		echo '<div class="wck-scroll" tabindex="0"><table><thead><tr>';
		foreach ( $headers as $header ) {
			echo '<th scope="col">' . esc_html( $header ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr>';
			foreach ( $row as $value ) {
				echo '<td>' . esc_html( (string) $value ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></div>';
		if ( ! $rows ) {
			echo '<p class="muted">' . esc_html( text( 'Записей пока нет.', 'No records yet.' ) ) . '</p>';
		}
	}

	public static function page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$page = sanitize_key( wp_unslash( $_GET['page'] ?? 'wck' ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only navigation.
		$notice   = sanitize_key( wp_unslash( $_GET['notice'] ?? '' ) );
		$sections = self::sections();
		if ( ! isset( $sections[ $page ] ) || ! current_user_can( $sections[ $page ][1] ) ) {
			wp_die( 'Forbidden', '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap wck"><header><div class="wck-mark" aria-hidden="true"><i></i><i></i><i></i></div><div><strong>WebCommerce Kit</strong><small>' . esc_html( get_bloginfo( 'name' ) ) . '</small></div><span class="wck-pill">' . esc_html( Webhook::demo() ? text( 'Локальный стенд', 'Local demo' ) : 'WooCommerce ' . WC_VERSION ) . '</span></header>';
		echo '<nav aria-label="WebCommerce">';
		foreach ( $sections as $slug => $section ) {
			if ( current_user_can( $section[1] ) ) {
				echo '<a href="' . esc_url( self::url( $slug ) ) . '"' . ( $slug === $page ? ' aria-current="page"' : '' ) . '>' . esc_html( $section[0] ) . '</a>';
			}
		}
		echo '</nav><h1>' . esc_html( $sections[ $page ][0] ) . '</h1>';
		if ( $notice ) {
			if ( in_array( $notice, array( 'preview', 'ok' ), true ) ) {
				echo '<p role="status" class="wck-notice">' . esc_html( 'preview' === $notice ? text( 'Предпросмотр готов. Изменения ещё не применены.', 'Preview ready. No changes applied.' ) : text( 'Действие выполнено.', 'Action complete.' ) ) . '</p>';
			} elseif ( 'event_product_conflict' === $notice ) {
				echo '<p role="alert" class="wck-notice error">' . esc_html( text( 'Этот запрос уже обработан для другого товара. Проверьте журнал и отправьте новый запрос.', 'This request was already used for a different product. Check the log and submit a fresh request.' ) ) . '</p>';
			} else {
				echo '<p role="alert" class="wck-notice error">' . esc_html( text( 'Не удалось выполнить действие. Проверьте данные: ', 'Request rejected. Check input: ' ) . $notice ) . '</p>';
			}
		}
		match ( $page ) {
			'wck-import' => self::imports(),
			'wck-export' => self::exports(),
			'wck-pricing' => self::pricing(),
			'wck-connect' => self::integrations(),
			'wck-audit' => self::audit(),
			'wck-logs' => self::logs(),
			default => self::overview(),
		};
		echo '<footer>WebCommerce Kit ' . esc_html( VERSION ) . ' &nbsp;·&nbsp; WP ' . esc_html( get_bloginfo( 'version' ) ) . ' &nbsp;·&nbsp; WooCommerce ' . esc_html( WC_VERSION ) . ' &nbsp;·&nbsp; ' . esc_html( text( 'Схема БД', 'DB schema' ) . ' ' . get_option( 'wck_schema' ) ) . '</footer></div>';
	}

	private static function overview(): void {
		global $wpdb;
		$metrics = array(
			text( 'Товары', 'Products' )               => wp_count_posts( 'product' )->publish,
			text( 'Вариации', 'Variations' )           => wp_count_posts( 'product_variation' )->publish,
			text( 'Ценовые правила', 'Pricing rules' ) => $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', Store::table( 'price_rule' ) ) ),
			text( 'Запросы КП', 'Quote requests' )     => wc_orders_count( 'wck-quote' ),
		);
		echo '<section class="wck-metrics">';
		foreach ( $metrics as $label => $metric ) {
			echo '<div><span>' . esc_html( $label ) . '</span><b>' . esc_html( number_format_i18n( (int) $metric ) ) . '</b></div>';
		}
		echo '</section><div class="wck-columns"><div>';
		self::runs();
		echo '</div><div>';
		self::card( text( 'Быстрый доступ', 'Quick access' ) );
		foreach ( array(
			'wck-import' => text( 'Открыть импорт', 'Open import' ),
			'wck-audit'  => text( 'Проверить магазин', 'Inspect store' ),
			'wck-logs'   => text( 'Посмотреть события', 'See events' ),
		) as $slug => $title ) {
			echo '<a class="wck-link" href="' . esc_url( self::url( $slug ) ) . '">' . esc_html( $title ) . '<span aria-hidden="true">→</span></a>';
		}
		echo '</section></div></div>';
		if ( current_user_can( self::CONFIG ) ) {
			self::card( text( 'Параметры', 'Settings' ), text( 'Управление ролями пользователей доступно в разделе «Пользователи» WordPress.', 'Assign users through the WordPress Users screen.' ) );
			self::form( 'settings' );
			echo '<label>' . esc_html( text( 'Строк в пакете', 'Rows per batch' ) ) . '<input name="size" type="number" min="1" max="40" value="' . esc_attr( get_option( 'wck_batch_size', 20 ) ) . '" required></label>';
			echo '<label class="wck-check"><input type="checkbox" name="operator" value="yes" ' . checked( get_role( 'wck_operator' )->has_cap( self::MANAGE ), true, false ) . '>' . esc_html( text( 'Оператор может импортировать и выгружать товары', 'Operators can import and export products' ) ) . '</label>';
			self::button( text( 'Сохранить', 'Save' ), true );
			echo '</section>';
		}
	}

	private static function runs(): void {
		global $wpdb;
		self::card( text( 'Последние импорты', 'Recent imports' ) );
		$runs = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id,created_at,status,total,done,failed FROM %i ORDER BY id DESC LIMIT 6',
				Store::table( 'import_run' )
			),
			ARRAY_A
		);
		if ( ! $runs ) {
			echo '<p>' . esc_html( text( 'Загрузите первый файл каталога.', 'Upload your first feed.' ) ) . '</p>';
		}
		foreach ( $runs as $run ) {
			echo '<a class="wck-run" href="' . esc_url( self::url( 'wck-import', $run['id'] ) ) . '"><b>#' . esc_html( $run['id'] ) . '</b><span>' . esc_html( $run['created_at'] ) . ' UTC</span><span class="wck-status">' . esc_html( self::label( $run['status'] ) ) . '</span><strong>' . esc_html( $run['done'] . '/' . $run['total'] ) . '</strong></a>';
		}
		echo '</section>';
	}

	private static function imports(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only job selection.
		$id = absint( $_GET['run'] ?? 0 );
		if ( $id ) {
			try {
				self::job( Catalog::run( $id ) );
			} catch ( \InvalidArgumentException $error ) {
				echo '<p role="alert">' . esc_html( text( 'Задание не найдено.', 'Job not found.' ) ) . '</p>';
			}
		}
		if ( current_user_can( self::MANAGE ) ) {
			self::card( text( 'Новый прайс-лист', 'New price list' ), text( 'UTF-8 · CSV, XML или YML · до 2 МиБ и 1000 строк. Сначала проверка, затем отдельный запуск.', 'UTF-8 · CSV, XML or YML · up to 2 MiB and 1,000 rows. Preview first, then start.' ) );
			self::form( 'preview' );
			echo '<label>' . esc_html( text( 'Файл каталога', 'Catalog file' ) ) . '<input type="file" name="feed" accept=".csv,.xml,.yml"></label>';
			if ( ! Webhook::demo() && defined( 'WCK_ALLOWED_HOSTS' ) && WCK_ALLOWED_HOSTS ) {
				echo '<label>HTTPS URL<input name="url" type="url"></label>';
			}
			echo '<details><summary>' . esc_html( text( 'Сопоставить колонки', 'Map columns' ) ) . '</summary><div class="wck-fields">';
			foreach ( Feed::FIELDS as $field ) {
				echo '<label>' . esc_html( $field ) . '<input name="map_' . esc_attr( $field ) . '" value="' . esc_attr( $field ) . '" maxlength="64"></label>';
			}
			echo '</div></details>';
			self::button( text( 'Проверить файл', 'Preview file' ) );
			echo '</section>';
		}
		self::runs();
	}

	private static function job( array $run ): void {
		$id        = $run['id'];
		$status    = $run['status'];
		$processed = $run['done'] + $run['failed'];
		self::card( text( 'Импорт', 'Import' ) . ' #' . $id . ' · ' . self::label( $status ) );
		echo '<div class="wck-progress" data-url="' . esc_url( rest_url( 'webcommerce/v1/imports/' . $id ) ) . '" data-status="' . esc_attr( $status ) . '">';
		echo '<progress aria-label="Progress" max="' . esc_attr( $run['total'] ) . '" value="' . esc_attr( $processed ) . '"></progress><strong aria-live="polite">' . esc_html( $processed . ' / ' . $run['total'] ) . '</strong></div>';
		echo '<p>' . esc_html( text( 'Готово', 'Done' ) . ': ' . $run['done'] . ' · ' . text( 'Ошибки', 'Errors' ) . ': ' . $run['failed'] ) . '</p>';
		if ( current_user_can( self::MANAGE ) ) {
			echo '<div class="wck-actions">';
			$commands = match ( $status ) {
				'preview' => array(
					'start'  => text( 'Запустить импорт', 'Start import' ),
					'cancel' => text( 'Отменить', 'Cancel' ),
				),
				'running' => array(
					'pause'  => text( 'Приостановить', 'Pause' ),
					'cancel' => text( 'Отменить', 'Cancel' ),
				),
				'paused' => array(
					'start'  => text( 'Продолжить', 'Resume' ),
					'cancel' => text( 'Отменить', 'Cancel' ),
				),
				default => array( 'erase' => text( 'Удалить историю задания', 'Erase job history' ) ),
			};
			if ( $run['failed'] ) {
				$commands['errors'] = text( 'Ошибки CSV', 'Errors CSV' );
			}
			foreach ( $commands as $command => $label ) {
				if ( 'errors' === $command || current_user_can( self::CONFIG ) || get_current_user_id() === $run['owner_id'] ) {
					self::form( $command, array( 'run' => $id ) );
					self::button( $label, 'start' !== $command );
				}
			}
			echo '</div>';
			if ( $run['failed'] ) {
				echo '<p>' . esc_html( text( 'Строки с ошибками пропускаются. Для stale_preview или fresh_preview_required сверьте остаток и цену, обновите файл и создайте новый предпросмотр.', 'Rows with errors are skipped. For stale_preview or fresh_preview_required, reconcile stock and price, update the file and preview again.' ) ) . '</p>';
			}
			$delta  = static function ( $item, $field ) {
				if ( 'variable' === ( $item['payload']['type'] ?? '' ) ) {
					return text( 'По вариантам', 'By variant' );
				}
				$old = $item['previous'][ $field ] ?? null;
				$new = $item['payload'][ $field ] ?? '·';
				return null !== $old && (string) $old !== (string) $new ? $old . ' → ' . $new : $new;
			};
			$sample = array_map(
				static fn( $item ) => array(
					$item['line_no'],
					$item['sku'],
					$item['payload']['name'] ?? '·',
					$delta( $item, 'price' ),
					$delta( $item, 'stock' ),
					$item['reason'] ? $item['reason'] : self::label( $item['status'] ),
				),
				Catalog::rows( $id )
			);
			self::grid( array( '#', 'SKU', text( 'Товар', 'Product' ), text( 'Цена', 'Price' ), text( 'Остаток', 'Stock' ), text( 'Статус', 'Status' ) ), $sample );
		}
		echo '</section>';
	}

	private static function exports(): void {
		self::card( text( 'Выгрузить товары', 'Export selected products' ), text( 'Укажите SKU через запятую, до 1000 позиций. Цены розничные, без данных клиентов.', 'Comma-separated SKUs, up to 1,000 rows. Retail prices only, no customer data.' ) );
		self::form( 'export' );
		echo '<label>SKU<input type="text" name="skus" placeholder="NORD-001, NORD-002" required></label><label>' . esc_html( text( 'Формат', 'Format' ) ) . '<select name="format"><option value="csv">CSV</option><option value="yml">YML</option></select></label>';
		self::button( text( 'Скачать', 'Download' ) );
		echo '</section>';
		self::logs( 'export' );
	}

	private static function tiers( bool $retail = false ): void {
		echo '<label>' . esc_html( text( 'Группа', 'Group' ) ) . '<select name="tier">';
		if ( $retail ) {
			echo '<option value="">' . esc_html( text( 'Розница', 'Retail' ) ) . '</option>';
		}
		foreach ( Pricing::TIERS as $tier ) {
			echo '<option value="' . esc_attr( $tier ) . '">' . esc_html( ucfirst( $tier ) ) . '</option>';
		}
		echo '</select></label>';
	}

	private static function pricing(): void {
		global $wpdb;
		self::card( text( 'Договорные условия', 'Contract terms' ), text( 'Укажите фиксированную цену или скидку от базовой цены. Правило заменит предыдущее для этой пары SKU и группы.', 'Set a fixed rate or a discount off regular price. This replaces the SKU/group rule.' ) );
		self::form( 'rule' );
		self::tiers();
		foreach ( array(
			'sku'     => 'SKU',
			'fixed'   => text( 'Цена', 'Price' ),
			'percent' => text( 'Скидка, %', 'Discount, %' ),
			'minimum' => text( 'Мин. партия', 'Min. lot' ),
		) as $key => $title ) {
			echo '<label>' . esc_html( $title ) . '<input name="' . esc_attr( $key ) . '" value="' . esc_attr(
				array(
					'minimum' => '1',
					'percent' => '0',
				)[ $key ] ?? ''
			) . '" ' . ( 'fixed' === $key ? '' : 'required' ) . '></label>';
		}
		self::button( text( 'Сохранить правило', 'Save rule' ) );
		echo '</section>';
		self::card( text( 'Назначить группу', 'Assign customer group' ) );
		self::form( 'assign' );
		echo '<label>' . esc_html( text( 'ID покупателя', 'Customer ID' ) ) . '<input name="customer" type="number" min="1" required></label>';
		self::tiers( true );
		self::button( text( 'Назначить', 'Assign' ) );
		echo '</section>';
		self::card( text( 'Активные правила', 'Active rules' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT id,tier,sku,fixed,percent,minimum FROM %i ORDER BY id DESC LIMIT 100', Store::table( 'price_rule' ) ), ARRAY_A );
		self::grid( array( '#', text( 'Группа', 'Group' ), 'SKU', text( 'Цена', 'Price' ), '%', text( 'От, шт.', 'Min. units' ) ), $rows );
		if ( $rows ) {
			self::form( 'remove' );
			echo '<label>' . esc_html( text( 'Номер правила', 'Rule ID' ) ) . '<input type="number" min="1" name="rule_id" required></label>';
			self::button( text( 'Удалить', 'Remove' ), true );
		}
		echo '</section>';
	}

	private static function integrations(): void {
		self::card( 'WooCommerce Webhook', Webhook::demo() ? text( 'Локальная петля: WooCommerce подписывает событие и отправляет его внутреннему REST-обработчику без сети.', 'Local loopback: the signed event reaches the internal REST consumer without networking.' ) : text( 'Адрес и секрет задаются только в wp-config.php.', 'Endpoint and secret are configured only in wp-config.php.' ) );
		echo '<p><code>POST ' . esc_html( rest_url( 'webcommerce/v1/events' ) ) . '</code></p>';
		if ( current_user_can( self::CONFIG ) && Webhook::target() ) {
			self::form( 'dispatch', array( 'request_id' => wp_generate_uuid4() ) );
			echo '<label>SKU<input name="sku" required placeholder="NORD-001"></label>';
			self::button( text( 'Отправить событие', 'Send event' ) );
		}
		echo '</section>';
		self::logs( 'outgoing' );
		self::logs( 'incoming' );
	}

	private static function audit(): void {
		$data = Diagnostics::status();
		self::card( text( 'Состояние магазина', 'Store health' ), text( 'Кеш: проверка конфигурации, а не фактических попаданий. Время запроса для 12 товаров.', 'Cache configuration, not measured hit rate. Query time for 12 products.' ) );
		$yes   = text( 'Да', 'Yes' );
		$no    = text( 'Нет', 'No' );
		$lines = array(
			'WordPress / WooCommerce / PHP'            => $data['wp'] . ' / ' . $data['wc'] . ' / ' . $data['php'],
			text( 'База данных (оценка)', 'Database (estimate)' ) => size_format( $data['database'], 1 ),
			'Cron / Action Scheduler'                  => $data['cron'] . ' · ' . ( null === $data['heartbeat'] ? text( 'нет отметки', 'no heartbeat' ) : $data['heartbeat'] . ' s' ),
			text( 'Сбои интеграций в журнале', 'Logged integration issues' ) => $data['integration_errors'],
			text( 'Объектный кеш / страничный кеш', 'Object / page cache' ) => ( $data['object_cache'] ? $yes : $no ) . ' / ' . ( $data['page_cache'] ? $yes : $no ),
			text( 'Запрос каталога', 'Catalog query' ) => $data['query_ms'] . ' ms',
			text( 'Последняя проба > 150 мс', 'Last probe > 150 ms' ) => $data['last_slow_ms'] ? $data['last_slow_ms'] . ' ms' : '—',
		);
		echo '<dl class="wck-diagnostics">';
		foreach ( $lines as $key => $value ) {
			echo '<div><dt>' . esc_html( $key ) . '</dt><dd>' . esc_html( $value ) . '</dd></div>';
		}
		echo '</dl>';
		if ( current_user_can( self::CONFIG ) ) {
			self::form( 'probe' );
			self::button( text( 'Измерить загрузку 40 товаров', 'Measure loading 40 products' ), true );
		}
		echo '</section>';
		self::card( text( 'Крупные изображения', 'Large images' ), text( 'Последние 100 изображений: ширина больше 1600 px или вес больше 450 КБ. Используйте готовые миниатюры в каталоге, оригиналы сохраняются.', 'Latest 100 images: wider than 1600 px or over 450 KB. Use existing catalog thumbnails without touching original files.' ) );
		$plan   = get_transient( 'wck_dry_' . get_current_user_id() );
		$images = $plan ? $plan['images'] : $data['images'];
		self::grid(
			array( 'ID', text( 'Ширина', 'Width' ), text( 'Размер файла', 'File size' ), text( 'Правило', 'Policy' ), text( 'Кандидат', 'Candidate' ) ),
			array_map(
				static fn( $image ) => array(
					$image['id'],
					$image['width'] . ' px',
					size_format( $image['bytes'], 1 ),
					$image['current'] ? $image['current'] : '—',
					$image['candidate'] ? $image['variant'] . ' px' : '—',
				),
				$images
			)
		);
		if ( current_user_can( self::CONFIG ) ) {
			echo '<div class="wck-actions">';
			self::form( 'dry' );
			echo '<label>' . esc_html( text( 'Предпросмотр размера', 'Preview size' ) ) . '<select name="size"><option>medium_large</option><option>medium</option><option>woocommerce_thumbnail</option></select></label>';
			self::button( text( 'Предпросмотр', 'Preview' ), true );
			if ( $plan && array_filter( array_column( $images, 'candidate' ) ) ) {
				self::form( 'apply', array( 'token' => $plan['token'] ) );
				self::button( text( 'Применить', 'Apply' ) . ' · ' . $plan['size'] );
			}
			if ( get_option( 'wck_sizes' ) ) {
				self::form( 'reset' );
				self::button( text( 'Сбросить правила показа', 'Reset display policy' ), true );
			}
			echo '</div>';
		}
		echo '</section>';
	}

	private static function logs( string $subject = '' ): void {
		global $wpdb;
		self::card( text( 'Журнал', 'Log' ) . ( $subject ? ' · ' . $subject : '' ), text( 'До 100 последних событий. Значение: номер задания, ID товара, объём выгрузки или время пробы в мс.', 'Last 100 events. Value: job ID, product ID, export count or probe duration (ms).' ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id,created_at,subject,outcome,magnitude FROM %i WHERE %s='' OR subject=%s ORDER BY id DESC LIMIT 100",
				Store::table( 'event_log' ),
				$subject,
				$subject
			),
			ARRAY_A
		);
		self::grid( array( '#', 'UTC', text( 'Событие', 'Event' ), text( 'Результат', 'Result' ), text( 'Значение', 'Value' ) ), $rows );
		echo '</section>';
	}
}
