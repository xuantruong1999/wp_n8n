<?php
/**
 * The centrally managed settings: which exist, where they are stored and what
 * kind of value each takes. Adding a setting means adding one entry here; the
 * Dashboard builds its form from what the site reports.
 *
 * Types: text, textarea (one item per line), bool, int, enum, and the types
 * with their own rules or site-specific choices: timezone, language,
 * permalink, page, category.
 */

defined( 'ABSPATH' ) || exit;

final class Company_MainWP_Settings_Schema {

	public const SECTIONS = array(
		'general'    => 'General',
		'writing'    => 'Writing',
		'reading'    => 'Reading',
		'discussion' => 'Discussion',
		'media'      => 'Media',
		'permalinks' => 'Permalinks',
	);

	private const OPEN_CLOSED = array(
		'open'   => 'Allowed',
		'closed' => 'Not allowed',
	);

	/** Contract field => definition. Anything else is refused. */
	public const FIELDS = array(
		// General.
		'title'                        => array(
			'section'  => 'general',
			'label'    => 'Site title',
			'option'   => 'blogname',
			'type'     => 'text',
			'max'      => 200,
			'required' => true,
		),
		'tagline'                      => array(
			'section' => 'general',
			'label'   => 'Tagline',
			'option'  => 'blogdescription',
			'type'    => 'text',
			'max'     => 300,
		),
		'timezone'                     => array(
			'section' => 'general',
			'label'   => 'Timezone',
			'option'  => 'timezone_string',
			'type'    => 'timezone',
			'hint'    => 'A city-based timezone, for example Asia/Ho_Chi_Minh or Australia/Sydney.',
		),
		'language'                     => array(
			'section' => 'general',
			'label'   => 'Site language',
			'option'  => 'WPLANG',
			'type'    => 'language',
			'hint'    => 'A WordPress locale, for example en_US, vi or fr_FR. A missing language pack is installed on the site.',
		),
		'date_format'                  => array(
			'section'  => 'general',
			'label'    => 'Date format',
			'option'   => 'date_format',
			'type'     => 'text',
			'max'      => 50,
			'required' => true,
			'hint'     => 'PHP date format, for example d/m/Y or F j, Y.',
		),
		'time_format'                  => array(
			'section'  => 'general',
			'label'    => 'Time format',
			'option'   => 'time_format',
			'type'     => 'text',
			'max'      => 50,
			'required' => true,
			'hint'     => 'PHP time format, for example H:i or g:i a.',
		),

		// Writing.
		'default_category'             => array(
			'section' => 'writing',
			'label'   => 'Default post category',
			'option'  => 'default_category',
			'type'    => 'category',
		),
		'default_post_format'          => array(
			'section' => 'writing',
			'label'   => 'Default post format',
			'option'  => 'default_post_format',
			'type'    => 'enum',
			'choices' => array(
				'0'       => 'Standard',
				'aside'   => 'Aside',
				'chat'    => 'Chat',
				'gallery' => 'Gallery',
				'link'    => 'Link',
				'image'   => 'Image',
				'quote'   => 'Quote',
				'status'  => 'Status',
				'video'   => 'Video',
				'audio'   => 'Audio',
			),
		),
		'ping_sites'                   => array(
			'section' => 'writing',
			'label'   => 'Update services',
			'option'  => 'ping_sites',
			'type'    => 'textarea',
			'max'     => 2000,
			'hint'    => 'One service URL per line. Notified when a post is published.',
		),

		// Reading.
		'show_on_front'                => array(
			'section' => 'reading',
			'label'   => 'Your homepage displays',
			'option'  => 'show_on_front',
			'type'    => 'enum',
			'choices' => array(
				'posts' => 'Your latest posts',
				'page'  => 'A static page',
			),
		),
		'page_on_front'                => array(
			'section' => 'reading',
			'label'   => 'Homepage',
			'option'  => 'page_on_front',
			'type'    => 'page',
			'hint'    => 'Used when the homepage displays a static page.',
		),
		'page_for_posts'               => array(
			'section' => 'reading',
			'label'   => 'Posts page',
			'option'  => 'page_for_posts',
			'type'    => 'page',
			'hint'    => 'Used when the homepage displays a static page.',
		),
		'posts_per_page'               => array(
			'section' => 'reading',
			'label'   => 'Blog pages show at most (posts)',
			'option'  => 'posts_per_page',
			'type'    => 'int',
			'min'     => 1,
			'max'     => 1000,
		),
		'posts_per_rss'                => array(
			'section' => 'reading',
			'label'   => 'Syndication feeds show the most recent (items)',
			'option'  => 'posts_per_rss',
			'type'    => 'int',
			'min'     => 1,
			'max'     => 1000,
		),
		'rss_use_excerpt'              => array(
			'section' => 'reading',
			'label'   => 'For each post in a feed, include',
			'option'  => 'rss_use_excerpt',
			'type'    => 'enum',
			'choices' => array(
				'0' => 'Full text',
				'1' => 'Excerpt',
			),
		),
		'blog_public'                  => array(
			'section' => 'reading',
			'label'   => 'Search engine visibility',
			'option'  => 'blog_public',
			'type'    => 'enum',
			'choices' => array(
				'1' => 'Search engines may index this site',
				'0' => 'Discourage search engines from indexing this site',
			),
		),

		// Discussion.
		'default_pingback_flag'        => array(
			'section' => 'discussion',
			'label'   => 'Attempt to notify any blogs linked to from the post',
			'option'  => 'default_pingback_flag',
			'type'    => 'bool',
		),
		'default_ping_status'          => array(
			'section' => 'discussion',
			'label'   => 'Link notifications from other blogs (pingbacks and trackbacks) on new posts',
			'option'  => 'default_ping_status',
			'type'    => 'enum',
			'choices' => self::OPEN_CLOSED,
		),
		'default_comment_status'       => array(
			'section' => 'discussion',
			'label'   => 'Comments on new posts',
			'option'  => 'default_comment_status',
			'type'    => 'enum',
			'choices' => self::OPEN_CLOSED,
		),
		'require_name_email'           => array(
			'section' => 'discussion',
			'label'   => 'Comment author must fill out name and email',
			'option'  => 'require_name_email',
			'type'    => 'bool',
		),
		'comment_registration'         => array(
			'section' => 'discussion',
			'label'   => 'Users must be registered and logged in to comment',
			'option'  => 'comment_registration',
			'type'    => 'bool',
		),
		'close_comments_for_old_posts' => array(
			'section' => 'discussion',
			'label'   => 'Automatically close comments on old posts',
			'option'  => 'close_comments_for_old_posts',
			'type'    => 'bool',
		),
		'close_comments_days_old'      => array(
			'section' => 'discussion',
			'label'   => 'Close comments on posts older than (days)',
			'option'  => 'close_comments_days_old',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 36500,
		),
		'show_comments_cookies_opt_in' => array(
			'section' => 'discussion',
			'label'   => 'Show the comments cookies opt-in checkbox',
			'option'  => 'show_comments_cookies_opt_in',
			'type'    => 'bool',
		),
		'thread_comments'              => array(
			'section' => 'discussion',
			'label'   => 'Enable threaded (nested) comments',
			'option'  => 'thread_comments',
			'type'    => 'bool',
		),
		'thread_comments_depth'        => array(
			'section' => 'discussion',
			'label'   => 'Threaded comments depth (levels)',
			'option'  => 'thread_comments_depth',
			'type'    => 'int',
			'min'     => 2,
			'max'     => 10,
		),
		'page_comments'                => array(
			'section' => 'discussion',
			'label'   => 'Break comments into pages',
			'option'  => 'page_comments',
			'type'    => 'bool',
		),
		'comments_per_page'            => array(
			'section' => 'discussion',
			'label'   => 'Top level comments per page',
			'option'  => 'comments_per_page',
			'type'    => 'int',
			'min'     => 1,
			'max'     => 1000,
		),
		'default_comments_page'        => array(
			'section' => 'discussion',
			'label'   => 'Comments page displayed by default',
			'option'  => 'default_comments_page',
			'type'    => 'enum',
			'choices' => array(
				'newest' => 'Last page',
				'oldest' => 'First page',
			),
		),
		'comment_order'                => array(
			'section' => 'discussion',
			'label'   => 'Comments at the top of each page',
			'option'  => 'comment_order',
			'type'    => 'enum',
			'choices' => array(
				'asc'  => 'Older',
				'desc' => 'Newer',
			),
		),
		'comments_notify'              => array(
			'section' => 'discussion',
			'label'   => 'Email me whenever anyone posts a comment',
			'option'  => 'comments_notify',
			'type'    => 'bool',
		),
		'moderation_notify'            => array(
			'section' => 'discussion',
			'label'   => 'Email me whenever a comment is held for moderation',
			'option'  => 'moderation_notify',
			'type'    => 'bool',
		),
		'comment_moderation'           => array(
			'section' => 'discussion',
			'label'   => 'Comment must be manually approved',
			'option'  => 'comment_moderation',
			'type'    => 'bool',
		),
		'comment_previously_approved'  => array(
			'section' => 'discussion',
			'label'   => 'Comment author must have a previously approved comment',
			'option'  => 'comment_previously_approved',
			'type'    => 'bool',
		),
		'comment_max_links'            => array(
			'section' => 'discussion',
			'label'   => 'Hold a comment in the queue if it contains this many links or more',
			'option'  => 'comment_max_links',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 1000,
		),
		'moderation_keys'              => array(
			'section' => 'discussion',
			'label'   => 'Comment moderation words',
			'option'  => 'moderation_keys',
			'type'    => 'textarea',
			'max'     => 10000,
			'hint'    => 'One word or IP address per line. A matching comment is held for moderation.',
		),
		'disallowed_keys'              => array(
			'section' => 'discussion',
			'label'   => 'Disallowed comment words',
			'option'  => 'disallowed_keys',
			'type'    => 'textarea',
			'max'     => 10000,
			'hint'    => 'One word or IP address per line. A matching comment goes to the Trash.',
		),
		'show_avatars'                 => array(
			'section' => 'discussion',
			'label'   => 'Show avatars',
			'option'  => 'show_avatars',
			'type'    => 'bool',
		),
		'avatar_rating'                => array(
			'section' => 'discussion',
			'label'   => 'Maximum avatar rating',
			'option'  => 'avatar_rating',
			'type'    => 'enum',
			'choices' => array(
				'G'  => 'G: suitable for all audiences',
				'PG' => 'PG: possibly offensive, audiences 13 and above',
				'R'  => 'R: adult audiences above 17',
				'X'  => 'X: even more mature than above',
			),
		),

		// Media.
		'thumbnail_size_w'             => array(
			'section' => 'media',
			'label'   => 'Thumbnail width (px)',
			'option'  => 'thumbnail_size_w',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'thumbnail_size_h'             => array(
			'section' => 'media',
			'label'   => 'Thumbnail height (px)',
			'option'  => 'thumbnail_size_h',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'thumbnail_crop'               => array(
			'section' => 'media',
			'label'   => 'Crop thumbnails to exact dimensions',
			'option'  => 'thumbnail_crop',
			'type'    => 'bool',
		),
		'medium_size_w'                => array(
			'section' => 'media',
			'label'   => 'Medium size max width (px)',
			'option'  => 'medium_size_w',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'medium_size_h'                => array(
			'section' => 'media',
			'label'   => 'Medium size max height (px)',
			'option'  => 'medium_size_h',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'large_size_w'                 => array(
			'section' => 'media',
			'label'   => 'Large size max width (px)',
			'option'  => 'large_size_w',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'large_size_h'                 => array(
			'section' => 'media',
			'label'   => 'Large size max height (px)',
			'option'  => 'large_size_h',
			'type'    => 'int',
			'min'     => 0,
			'max'     => 10000,
		),
		'uploads_use_yearmonth_folders' => array(
			'section' => 'media',
			'label'   => 'Organize uploads into month- and year-based folders',
			'option'  => 'uploads_use_yearmonth_folders',
			'type'    => 'bool',
		),

		// Permalinks.
		'permalink_structure'          => array(
			'section'     => 'permalinks',
			'label'       => 'Permalink structure',
			'option'      => 'permalink_structure',
			'type'        => 'permalink',
			'hint'        => 'Empty for plain links (?p=123), or a structure that starts with / and has at least one tag such as %postname%.',
			'suggestions' => array(
				'/%postname%/',
				'/%year%/%monthnum%/%day%/%postname%/',
				'/%year%/%monthnum%/%postname%/',
				'/archives/%post_id%',
			),
		),
	);
}
