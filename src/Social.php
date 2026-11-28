<?php
/**
 * Social posts stored with each item: a short post (Bluesky, X, Threads, Mastodon), a longer one
 * (Facebook, LinkedIn, Pinterest), hashtags, and whether it has been reviewed.
 *
 * Other plugins read them with WhereToBuy\Social::get( $id ) or the REST fields, and should only
 * post items where Social::isReady( $id ) is true (reviewed, with a short post).
 *
 * @package WhereToBuy
 */

declare(strict_types=1);

namespace WhereToBuy;

final class Social {

	public const SHORT  = '_wtb_social_short';
	public const LONG   = '_wtb_social_long';
	public const TAGS   = '_wtb_social_tags';
	public const STATUS = '_wtb_social_status';

	/** When the AI last wrote for this item (Unix time), and whether it read the store page. */
	public const AI_AT     = '_wtb_ai_at';
	public const AI_SOURCE = '_wtb_ai_source';

	/** The product's own page for the AI to read, when store links redirect through a bot check. */
	public const READ_PAGE = '_wtb_read_page';

	public const REVIEWED     = 'reviewed';
	public const NEEDS_REVIEW = 'needs_review';

	/** Character limits the editor shows and the AI is asked to keep to. */
	public const SHORT_MAX = 240;
	public const LONG_MAX  = 700;

	public static function init(): void {
		add_action( 'init', array( self::class, 'registerMeta' ) );
	}

	public static function registerMeta(): void {
		$auth = static fn ( $allowed, $key, $post_id ): bool => current_user_can( 'edit_post', (int) $post_id );
		foreach ( array( self::SHORT, self::LONG, self::TAGS, self::STATUS, self::AI_SOURCE, self::READ_PAGE ) as $key ) {
			register_post_meta(
				Items::POST_TYPE,
				$key,
				array(
					'type'          => 'string',
					'single'        => true,
					'show_in_rest'  => true,
					'auth_callback' => $auth,
				)
			);
		}
		register_post_meta(
			Items::POST_TYPE,
			self::AI_AT,
			array(
				'type'          => 'integer',
				'single'        => true,
				'show_in_rest'  => true,
				'auth_callback' => $auth,
			)
		);
	}

	/**
	 * An item's social posts.
	 *
	 * @param int $item_id Item.
	 * @return array{short: string, long: string, tags: list<string>, status: string, reviewed: bool}
	 */
	public static function get( int $item_id ): array {
		$status = (string) get_post_meta( $item_id, self::STATUS, true );
		return array(
			'short'    => (string) get_post_meta( $item_id, self::SHORT, true ),
			'long'     => (string) get_post_meta( $item_id, self::LONG, true ),
			'tags'     => self::parseTags( (string) get_post_meta( $item_id, self::TAGS, true ) ),
			'status'   => $status,
			'reviewed' => self::REVIEWED === $status,
		);
	}

	/**
	 * Whether an item can go into social posts: published, reviewed and with a short post.
	 *
	 * @param int $item_id Item.
	 */
	public static function isReady( int $item_id ): bool {
		$s = self::get( $item_id );
		return 'publish' === get_post_status( $item_id ) && $s['reviewed'] && '' !== $s['short'];
	}

	/**
	 * Published items that are ready for social posts.
	 *
	 * @return list<int>
	 */
	public static function readyItems(): array {
		$ids = get_posts(
			array(
				'post_type'      => Items::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- small list, admin and cron only.
					array(
						'key'   => self::STATUS,
						'value' => self::REVIEWED,
					),
					array(
						'key'     => self::SHORT,
						'value'   => '',
						'compare' => '!=',
					),
				),
			)
		);
		return array_map( 'intval', $ids );
	}

	/**
	 * Save an item's social posts.
	 *
	 * @param int                  $item_id Item.
	 * @param array<string, mixed> $values  short, long, tags (string or list), status.
	 */
	public static function save( int $item_id, array $values ): void {
		if ( array_key_exists( 'short', $values ) ) {
			self::put( $item_id, self::SHORT, self::clean( (string) $values['short'] ) );
		}
		if ( array_key_exists( 'long', $values ) ) {
			self::put( $item_id, self::LONG, self::clean( (string) $values['long'] ) );
		}
		if ( array_key_exists( 'tags', $values ) ) {
			$tags = is_array( $values['tags'] ) ? $values['tags'] : self::parseTags( (string) $values['tags'] );
			self::put( $item_id, self::TAGS, implode( ' ', self::parseTags( implode( ' ', array_map( 'strval', $tags ) ) ) ) );
		}
		if ( array_key_exists( 'status', $values ) ) {
			$status = (string) $values['status'];
			self::put( $item_id, self::STATUS, in_array( $status, array( self::REVIEWED, self::NEEDS_REVIEW ), true ) ? $status : '' );
		}
	}

	/**
	 * Hashtags from text: "#dogs, service dogs #books" becomes #dogs #servicedogs #books.
	 *
	 * @param string $text Hashtags separated by spaces or commas.
	 * @return list<string>
	 */
	public static function parseTags( string $text ): array {
		$tags = array();
		// "#a #b" or "a, b" split on # and commas (so "#service dogs" stays one tag); "a b" splits on spaces.
		$pattern = preg_match( '/[#,\n]/u', $text ) ? '/[,\n]+|(?=#)/u' : '/\s+/u';
		foreach ( preg_split( $pattern, $text ) ?: array() as $part ) {
			$tag = preg_replace( '/[^\p{L}\p{N}_]+/u', '', (string) $part );
			if ( null !== $tag && '' !== $tag ) {
				$tags[ mb_strtolower( $tag ) ] = '#' . $tag;
			}
		}
		return array_values( array_slice( $tags, 0, 10 ) );
	}

	/**
	 * Plain text, with paragraph breaks kept.
	 *
	 * @param string $text Text.
	 */
	private static function clean( string $text ): string {
		$text = sanitize_textarea_field( $text );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", $text ) );
	}

	/**
	 * Update a meta value, or delete it when empty.
	 *
	 * @param int    $item_id Item.
	 * @param string $key     Meta key.
	 * @param string $value   Value.
	 */
	private static function put( int $item_id, string $key, string $value ): void {
		if ( '' === $value ) {
			delete_post_meta( $item_id, $key );
		} else {
			update_post_meta( $item_id, $key, $value );
		}
	}
}
