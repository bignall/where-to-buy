<?php
/**
 * The "Social posts" box on the item editor (with the Write with AI button), and the Social
 * column, filter and "Write with AI" bulk action in the Items list.
 *
 * @package WhereToBuy
 */

declare(strict_types=1);

namespace WhereToBuy\Admin;

use WhereToBuy\Ai\Queue;
use WhereToBuy\Ai\Settings as AiSettings;
use WhereToBuy\App;
use WhereToBuy\Items;
use WhereToBuy\Social;

final class SocialBox {

	private const NONCE  = 'wtb_social_nonce';
	private const FILTER = 'wtb_social';
	private const BULK   = 'wtb_ai_write';

	public static function init(): void {
		add_action( 'add_meta_boxes_' . Items::POST_TYPE, array( self::class, 'addBox' ), 20 );
		add_action( 'save_post_' . Items::POST_TYPE, array( self::class, 'save' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'assets' ) );
		add_filter( 'manage_' . Items::POST_TYPE . '_posts_columns', array( self::class, 'columns' ), 20 );
		add_action( 'manage_' . Items::POST_TYPE . '_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filterMenu' ) );
		add_action( 'pre_get_posts', array( self::class, 'filterQuery' ) );
		add_filter( 'bulk_actions-edit-' . Items::POST_TYPE, array( self::class, 'bulkActions' ) );
		add_filter( 'handle_bulk_actions-edit-' . Items::POST_TYPE, array( self::class, 'handleBulk' ), 10, 3 );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
	}

	public static function addBox(): void {
		$classic = ! use_block_editor_for_post_type( Items::POST_TYPE );
		add_meta_box( 'wtb-social', __( 'Social posts', 'where-to-buy' ), array( self::class, 'render' ), Items::POST_TYPE, $classic ? 'wtb_top' : 'normal', 'default' );
	}

	public static function assets( string $hook ): void {
		$screen = get_current_screen();
		if ( ! $screen || Items::POST_TYPE !== $screen->post_type || ! in_array( $hook, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'wtb-ai-editor', App::url( 'assets/ai-editor.js' ), array( 'wp-api-fetch' ), App::version(), true );
		wp_localize_script(
			'wtb-ai-editor',
			'wtbAi',
			array(
				'item'    => (int) get_the_ID(),
				'short'   => Social::SHORT_MAX,
				'long'    => Social::LONG_MAX,
				'text'    => array(
					'working'   => __( 'Claude is reading and writing. This can take a minute or two…', 'where-to-buy' ),
					'done'      => __( 'Done. Read it through, change anything that isn’t right, then save.', 'where-to-buy' ),
					'readPage'  => __( 'Claude read the store page.', 'where-to-buy' ),
					'fromItem'  => __( 'Written from the item’s own text.', 'where-to-buy' ),
					'kept'      => __( 'Fields that already had text were kept. Tick “Replace what’s there” to rewrite them.', 'where-to-buy' ),
					'failed'    => __( 'Writing failed:', 'where-to-buy' ),
					'imageDone' => __( 'Photo set.', 'where-to-buy' ),
					'saveFirst' => __( 'Save the item once (as a draft is fine) before writing with AI.', 'where-to-buy' ),
				),
			)
		);
	}

	public static function render( \WP_Post $post ): void {
		$s      = Social::get( $post->ID );
		$at     = (int) get_post_meta( $post->ID, Social::AI_AT, true );
		$source = (string) get_post_meta( $post->ID, Social::AI_SOURCE, true );
		wp_nonce_field( self::NONCE, self::NONCE );
		?>
		<div class="wtb-ai">
			<?php if ( AiSettings::isConfigured() ) : ?>
				<p class="wtb-ai__bar">
					<button type="button" class="button button-secondary wtb-ai__write"><?php esc_html_e( 'Write with AI', 'where-to-buy' ); ?></button>
					<span class="wtb-ai__opts">
						<label><input type="checkbox" class="wtb-ai__fill" value="description" checked /> <?php esc_html_e( 'Short description', 'where-to-buy' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__fill" value="notes" checked /> <?php esc_html_e( 'Longer notes', 'where-to-buy' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__fill" value="social" checked /> <?php esc_html_e( 'Social posts', 'where-to-buy' ); ?></label>
						<label><input type="checkbox" class="wtb-ai__replace" /> <?php esc_html_e( 'Replace what’s there', 'where-to-buy' ); ?></label>
					</span>
				</p>
				<p class="wtb-ai__page">
					<label for="wtb-read-page"><?php esc_html_e( 'Product page for AI (optional)', 'where-to-buy' ); ?></label>
					<input type="url" id="wtb-read-page" name="wtb_social[read_page]" class="large-text" placeholder="https://" value="<?php echo esc_attr( (string) get_post_meta( $post->ID, Social::READ_PAGE, true ) ); ?>" />
					<span class="description"><?php esc_html_e( 'The product’s own sales page, for Claude to read. Only needed when the store link goes through a page Claude can’t get past (WarriorPlus does this). Save the item after changing it.', 'where-to-buy' ); ?></span>
				</p>
				<p class="wtb-ai__status" role="status" aria-live="polite"></p>
				<div class="wtb-ai__image" hidden>
					<img alt="" />
					<p><button type="button" class="button wtb-ai__use-image"><?php esc_html_e( 'Use as the item’s photo', 'where-to-buy' ); ?></button>
					<span class="description"><?php esc_html_e( 'Product image from the sales page. Only use images the seller lets affiliates use.', 'where-to-buy' ); ?></span></p>
				</div>
			<?php else : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the AI Writing settings. */
						wp_kses_post( __( 'Add an Anthropic API key under <a href="%s">AI Writing</a> to write these with AI.', 'where-to-buy' ) ),
						esc_url( AiSettingsPage::url() )
					);
					?>
				</p>
			<?php endif; ?>
		</div>

		<p>
			<label for="wtb-social-short"><strong><?php esc_html_e( 'Short post', 'where-to-buy' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Bluesky, X, Threads and Mastodon. A link to this item and a disclosure are added when it’s posted.', 'where-to-buy' ); ?></span></label>
			<textarea id="wtb-social-short" name="wtb_social[short]" rows="3" class="large-text wtb-count" data-max="<?php echo esc_attr( (string) Social::SHORT_MAX ); ?>"><?php echo esc_textarea( $s['short'] ); ?></textarea>
			<span class="wtb-count__out description"></span>
		</p>
		<p>
			<label for="wtb-social-long"><strong><?php esc_html_e( 'Longer post', 'where-to-buy' ); ?></strong>
			<span class="description"><?php esc_html_e( 'Facebook, LinkedIn and Pinterest.', 'where-to-buy' ); ?></span></label>
			<textarea id="wtb-social-long" name="wtb_social[long]" rows="5" class="large-text wtb-count" data-max="<?php echo esc_attr( (string) Social::LONG_MAX ); ?>"><?php echo esc_textarea( $s['long'] ); ?></textarea>
			<span class="wtb-count__out description"></span>
		</p>
		<p>
			<label for="wtb-social-tags"><strong><?php esc_html_e( 'Hashtags', 'where-to-buy' ); ?></strong></label>
			<input type="text" id="wtb-social-tags" name="wtb_social[tags]" class="large-text" value="<?php echo esc_attr( implode( ' ', $s['tags'] ) ); ?>" placeholder="#servicedogs #books" />
		</p>
		<p class="wtb-social__review">
			<label><input type="checkbox" name="wtb_social[reviewed]" value="1" <?php checked( $s['reviewed'] ); ?> />
			<strong><?php esc_html_e( 'Reviewed: ready for social posts', 'where-to-buy' ); ?></strong></label>
			<?php if ( Social::NEEDS_REVIEW === $s['status'] ) : ?>
				<span class="wtb-status wtb-status--warn"><?php esc_html_e( 'Written by AI, needs review', 'where-to-buy' ); ?></span>
			<?php endif; ?>
			<?php if ( $at ) : ?>
				<br /><span class="description">
				<?php
				printf(
					/* translators: 1: date, 2: where the text came from. */
					esc_html__( 'Last written with AI on %1$s (%2$s).', 'where-to-buy' ),
					esc_html( wp_date( (string) get_option( 'date_format' ), $at ) ),
					'page' === $source ? esc_html__( 'read the store page', 'where-to-buy' ) : esc_html__( 'from the item’s own text', 'where-to-buy' )
				);
				?>
				</span>
			<?php endif; ?>
		</p>
		<?php
	}

	public static function save( int $post_id, \WP_Post $post ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Social::save() sanitizes each field.
		$raw    = isset( $_POST['wtb_social'] ) && is_array( $_POST['wtb_social'] ) ? wp_unslash( $_POST['wtb_social'] ) : array();
		$status = ! empty( $raw['reviewed'] ) ? Social::REVIEWED : ( Social::NEEDS_REVIEW === Social::get( $post_id )['status'] ? Social::NEEDS_REVIEW : '' );
		Social::save(
			$post_id,
			array(
				'short'  => (string) ( $raw['short'] ?? '' ),
				'long'   => (string) ( $raw['long'] ?? '' ),
				'tags'   => (string) ( $raw['tags'] ?? '' ),
				'status' => $status,
			)
		);
		$page = esc_url_raw( trim( (string) ( $raw['read_page'] ?? '' ) ), array( 'http', 'https' ) );
		if ( '' !== $page ) {
			update_post_meta( $post_id, Social::READ_PAGE, $page );
		} else {
			delete_post_meta( $post_id, Social::READ_PAGE );
		}
		// The AI button doesn't save; remember that this item was written with AI once it is.
		if ( ! empty( $raw['ai_at'] ) ) {
			update_post_meta( $post_id, Social::AI_AT, time() );
			update_post_meta( $post_id, Social::AI_SOURCE, 'page' === ( $raw['ai_source'] ?? '' ) ? 'page' : 'item' );
		}
	}

	/** @param array<string, string> $cols */
	public static function columns( array $cols ): array {
		$new = array();
		foreach ( $cols as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'wtb_stores' === $key ) {
				$new['wtb_social'] = __( 'Social', 'where-to-buy' );
			}
		}
		if ( ! isset( $new['wtb_social'] ) ) {
			$new['wtb_social'] = __( 'Social', 'where-to-buy' );
		}
		return $new;
	}

	public static function column( string $col, int $post_id ): void {
		if ( 'wtb_social' !== $col ) {
			return;
		}
		$s = Social::get( $post_id );
		if ( '' === $s['short'] ) {
			echo '<span class="description">—</span>';
		} elseif ( $s['reviewed'] ) {
			echo '<span class="wtb-status wtb-status--ok">' . esc_html__( 'Ready', 'where-to-buy' ) . '</span>';
		} else {
			echo '<span class="wtb-status wtb-status--warn">' . esc_html__( 'Needs review', 'where-to-buy' ) . '</span>';
		}
	}

	public static function filterMenu( string $post_type ): void {
		if ( Items::POST_TYPE !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		$current = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		$choices = array(
			''             => __( 'All social posts', 'where-to-buy' ),
			'ready'        => __( 'Ready for social', 'where-to-buy' ),
			'needs_review' => __( 'Needs review', 'where-to-buy' ),
			'none'         => __( 'No social posts', 'where-to-buy' ),
		);
		echo '<label class="screen-reader-text" for="wtb-social-filter">' . esc_html__( 'Filter by social posts', 'where-to-buy' ) . '</label>';
		echo '<select name="' . esc_attr( self::FILTER ) . '" id="wtb-social-filter">';
		foreach ( $choices as $value => $label ) {
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	public static function filterQuery( \WP_Query $query ): void {
		if ( ! is_admin() || ! $query->is_main_query() || Items::POST_TYPE !== $query->get( 'post_type' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		$filter = isset( $_GET[ self::FILTER ] ) ? sanitize_key( wp_unslash( $_GET[ self::FILTER ] ) ) : '';
		$meta   = (array) $query->get( 'meta_query' );
		if ( 'ready' === $filter ) {
			$meta[] = array(
				'key'   => Social::STATUS,
				'value' => Social::REVIEWED,
			);
		} elseif ( 'needs_review' === $filter ) {
			$meta[] = array(
				'key'   => Social::STATUS,
				'value' => Social::NEEDS_REVIEW,
			);
		} elseif ( 'none' === $filter ) {
			$meta[] = array(
				'key'     => Social::SHORT,
				'compare' => 'NOT EXISTS',
			);
		} else {
			return;
		}
		$query->set( 'meta_query', $meta );
	}

	/** @param array<string, string> $actions */
	public static function bulkActions( array $actions ): array {
		if ( AiSettings::isConfigured() ) {
			$actions[ self::BULK ] = __( 'Write with AI', 'where-to-buy' );
		}
		return $actions;
	}

	/**
	 * @param string    $redirect Where to go after.
	 * @param string    $action   Bulk action.
	 * @param list<int> $ids      Chosen items.
	 */
	public static function handleBulk( string $redirect, string $action, array $ids ): string {
		if ( self::BULK !== $action || ! current_user_can( 'edit_posts' ) ) {
			return $redirect;
		}
		$ids = array_values( array_filter( array_map( 'intval', $ids ), static fn ( int $id ): bool => current_user_can( 'edit_post', $id ) ) );
		Queue::add( $ids );
		return add_query_arg( 'wtb_ai_queued', count( $ids ), $redirect );
	}

	/** On the Items list: how bulk writing is going. */
	public static function notice(): void {
		$screen = get_current_screen();
		if ( ! $screen || 'edit-' . Items::POST_TYPE !== $screen->id ) {
			return;
		}
		$pending = count( Queue::pending() );
		$status  = Queue::status();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$queued = isset( $_GET['wtb_ai_queued'] ) ? absint( $_GET['wtb_ai_queued'] ) : 0;
		if ( $queued ) {
			/* translators: %d: number of items. */
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( sprintf( _n( '%d item is queued for writing with AI. They’re written one at a time in the background and marked “Needs review”.', '%d items are queued for writing with AI. They’re written one at a time in the background and marked “Needs review”.', $queued, 'where-to-buy' ), $queued ) ) . '</p></div>';
		} elseif ( $pending ) {
			/* translators: 1: items left, 2: items done. */
			echo '<div class="notice notice-info"><p>' . esc_html( sprintf( __( 'Writing with AI: %1$d left, %2$d done. Reload to see progress.', 'where-to-buy' ), $pending, $status['done'] ) ) . '</p></div>';
		}
		if ( $status['failed'] && ! $pending ) {
			/* translators: 1: number of failed items, 2: the last error. */
			echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html( sprintf( __( 'Writing with AI failed for %1$d item(s). Last error: %2$s', 'where-to-buy' ), $status['failed'], $status['error'] ) ) . '</p></div>';
			// Shown once.
			update_option( Queue::STATUS, array_merge( $status, array( 'failed' => 0, 'error' => '' ) ), false );
		}
	}
}
