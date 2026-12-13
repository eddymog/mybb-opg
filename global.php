<?php
/**
 * MyBB 1.8
 * Copyright 2014 MyBB Group, All Rights Reserved
 *
 * Website: http://www.mybb.com
 * License: http://www.mybb.com/about/license
 *
 */

$working_dir = dirname(__FILE__);
if(!$working_dir)
{
	$working_dir = '.';
}

$shutdown_queries = $shutdown_functions = array();

// Load main MyBB core file which begins all of the magic
require_once $working_dir.'/inc/init.php';

// Read the usergroups cache as well as the moderators cache
$groupscache = $cache->read('usergroups');

// If the groups cache doesn't exist, update it and re-read it
if(!is_array($groupscache))
{
	$cache->update_usergroups();
	$groupscache = $cache->read('usergroups');
}

$current_page = my_strtolower(basename(THIS_SCRIPT));

// Send page headers - don't send no-cache headers for attachment.php
if($current_page != 'attachment.php')
{
	send_page_headers();
}

// Do not use session system for defined pages
if((isset($mybb->input['action']) && isset($nosession[$mybb->input['action']])) || (isset($mybb->input['thumbnail']) && $current_page == 'attachment.php'))
{
	define('NO_ONLINE', 1);
}

// Create session for this user
require_once MYBB_ROOT.'inc/class_session.php';
$session = new session;
$session->init();
$mybb->session = &$session;

$mybb->user['ismoderator'] = is_moderator(0, '', $mybb->user['uid']);

// Set our POST validation code here
$mybb->post_code = generate_post_check();

// Set and load the language
if(isset($mybb->input['language']) && $lang->language_exists($mybb->get_input('language')) && verify_post_check($mybb->get_input('my_post_key'), true))
{
	$mybb->settings['bblanguage'] = $mybb->get_input('language');
	// If user is logged in, update their language selection with the new one
	if($mybb->user['uid'])
	{
		if(isset($mybb->cookies['mybblang']))
		{
			my_unsetcookie('mybblang');
		}

		$db->update_query('users', array('language' => $db->escape_string($mybb->settings['bblanguage'])), "uid = '{$mybb->user['uid']}'");
	}
	// Guest = cookie
	else
	{
		my_setcookie('mybblang', $mybb->settings['bblanguage']);
	}
	$mybb->user['language'] = $mybb->settings['bblanguage'];
}
// Cookied language!
else if(!$mybb->user['uid'] && !empty($mybb->cookies['mybblang']) && $lang->language_exists($mybb->cookies['mybblang']))
{
	$mybb->settings['bblanguage'] = $mybb->cookies['mybblang'];
}
else if(!isset($mybb->settings['bblanguage']))
{
	$mybb->settings['bblanguage'] = 'english';
}

// Load language
$lang->set_language($mybb->settings['bblanguage']);
$lang->load('global');
$lang->load('messages');

// Wipe lockout cookie if enough time has passed
if(isset($mybb->cookies['lockoutexpiry']) && $mybb->cookies['lockoutexpiry'] < TIME_NOW)
{
	my_unsetcookie('lockoutexpiry');
}

// Run global_start plugin hook now that the basics are set up
$plugins->run_hooks('global_start');

if(function_exists('mb_internal_encoding') && !empty($lang->settings['charset']))
{
	@mb_internal_encoding($lang->settings['charset']);
}

// Select the board theme to use.
$loadstyle = '';
$load_from_forum = $load_from_user = 0;
$style = array();

// The user used our new quick theme changer
if(isset($mybb->input['theme']) && verify_post_check($mybb->get_input('my_post_key'), true))
{
	// Set up user handler.
	require_once MYBB_ROOT.'inc/datahandlers/user.php';
	$userhandler = new UserDataHandler('update');

	$user = array(
		'uid'	=> $mybb->user['uid'],
		'style'	=> $mybb->get_input('theme', MyBB::INPUT_INT),
		'usergroup'	=> $mybb->user['usergroup'],
		'additionalgroups'	=> $mybb->user['additionalgroups']
	);

	$userhandler->set_data($user);

	// validate_user verifies the style if it is set in the data array.
	if($userhandler->validate_user())
	{
		$mybb->user['style'] = $user['style'];

		// If user is logged in, update their theme selection with the new one
		if($mybb->user['uid'])
		{
			if(isset($mybb->cookies['mybbtheme']))
			{
				my_unsetcookie('mybbtheme');
			}

			$userhandler->update_user();
		}
		// Guest = cookie
		else
		{
			my_setcookie('mybbtheme', $user['style']);
		}
	}
}
// Cookied theme!
else if(!$mybb->user['uid'] && !empty($mybb->cookies['mybbtheme']))
{
	$mybb->user['style'] = (int)$mybb->cookies['mybbtheme'];
}

// This user has a custom theme set in their profile
if(isset($mybb->user['style']) && (int)$mybb->user['style'] != 0)
{
	$mybb->user['style'] = (int)$mybb->user['style'];

	$loadstyle = "tid = '{$mybb->user['style']}'";
	$load_from_user = 1;
}

$valid = array(
	'showthread.php',
	'forumdisplay.php',
	'newthread.php',
	'newreply.php',
	'ratethread.php',
	'editpost.php',
	'polls.php',
	'sendthread.php',
	'printthread.php',
	'moderation.php'
);

if(in_array($current_page, $valid))
{
	cache_forums();

	// If we're accessing a post, fetch the forum theme for it and if we're overriding it
	if(isset($mybb->input['pid']) && THIS_SCRIPT != "polls.php")
	{
		$query = $db->simple_select("posts", "fid", "pid = '{$mybb->input['pid']}'", array("limit" => 1));

		if($db->num_rows($query) > 0 && $fid = $db->fetch_field($query, 'fid'))
		{
			$style = $forum_cache[$fid];
			$load_from_forum = 1;
		}
	}
	// We have a thread id and a forum id, we can easily fetch the theme for this forum
	else if(isset($mybb->input['tid']))
	{
		$query = $db->simple_select('threads', 'fid', "tid = '{$mybb->input['tid']}'", array('limit' => 1));

		if($db->num_rows($query) > 0 && $fid = $db->fetch_field($query, 'fid'))
		{
			$style = $forum_cache[$fid];
			$load_from_forum = 1;
		}
	}
	// If we're accessing poll results, fetch the forum theme for it and if we're overriding it
	else if(isset($mybb->input['pid']) && THIS_SCRIPT == "polls.php")
	{
		$query = $db->query("SELECT t.fid FROM ".TABLE_PREFIX."polls p INNER JOIN ".TABLE_PREFIX."threads t ON (t.tid=p.tid) WHERE p.pid = '{$mybb->input['pid']}' LIMIT 1");

		if($db->num_rows($query) > 0 && $fid = $db->fetch_field($query, 'fid'))
		{
			$style = $forum_cache[$fid];
			$load_from_forum = 1;
		}
	}
	// We have a forum id - simply load the theme from it
	else if(isset($mybb->input['fid']) && isset($forum_cache[$mybb->input['fid']]))
	{
		$style = $forum_cache[$mybb->input['fid']];
		$load_from_forum = 1;
	}
}
unset($valid);

// From all of the above, a theme was found
if(isset($style['style']) && $style['style'] > 0)
{
	$style['style'] = (int)$style['style'];

	// This theme is forced upon the user, overriding their selection
	if($style['overridestyle'] == 1 || !isset($mybb->user['style']))
	{
		$loadstyle = "tid = '{$style['style']}'";
	}
}

// After all of that no theme? Load the board default
if(empty($loadstyle))
{
	$loadstyle = "def='1'";
}

// Fetch the theme to load from the cache
if($loadstyle != "def='1'")
{
	$query = $db->simple_select('themes', 'name, tid, properties, stylesheets, allowedgroups', $loadstyle, array('limit' => 1));
	$theme = $db->fetch_array($query);

	if(isset($theme['tid']) && !$load_from_forum && !is_member($theme['allowedgroups']) && $theme['allowedgroups'] != 'all')
	{
		if($load_from_user == 1)
		{
			$db->update_query('users', array('style' => 0), "style='{$mybb->user['style']}' AND uid='{$mybb->user['uid']}'");
		}

		if(isset($mybb->cookies['mybbtheme']))
		{
			my_unsetcookie('mybbtheme');
		}

		$loadstyle = "def='1'";
	}
}

if($loadstyle == "def='1'")
{
	if(!$cache->read('default_theme'))
	{
		$cache->update_default_theme();
	}

	$theme = $cache->read('default_theme');

	$load_from_forum = $load_from_user = 0;
}

// No theme was found - we attempt to load the master or any other theme
if(!isset($theme['tid']) || isset($theme['tid']) && !$theme['tid'])
{
	// Missing theme was from a forum, run a query to set any forums using the theme to the default
	if($load_from_forum == 1)
	{
		$db->update_query('forums', array('style' => 0), "style = '{$style['style']}'");
	}
	// Missing theme was from a user, run a query to set any users using the theme to the default
	else if($load_from_user == 1)
	{
		$db->update_query('users', array('style' => 0), "style = '{$mybb->user['style']}'");
	}

	// Attempt to load the master or any other theme if the master is not available
	$query = $db->simple_select('themes', 'name, tid, properties, stylesheets', '', array('order_by' => 'tid', 'limit' => 1));
	$theme = $db->fetch_array($query);
}
$theme = @array_merge($theme, my_unserialize($theme['properties']));

// Fetch all necessary stylesheets
$stylesheets = '';
$theme['stylesheets'] = my_unserialize($theme['stylesheets']);
$stylesheet_scripts = array("global", basename($_SERVER['PHP_SELF']));
if(!empty($theme['color']))
{
	$stylesheet_scripts[] = $theme['color'];
}
$stylesheet_actions = array("global");
if(!empty($mybb->input['action']))
{
	$stylesheet_actions[] = $mybb->get_input('action');
}
foreach($stylesheet_scripts as $stylesheet_script)
{
	// Load stylesheets for global actions and the current action
	foreach($stylesheet_actions as $stylesheet_action)
	{
		if(!$stylesheet_action)
		{
			continue;
		}

		if(!empty($theme['stylesheets'][$stylesheet_script][$stylesheet_action]))
		{
			// Actually add the stylesheets to the list
			foreach($theme['stylesheets'][$stylesheet_script][$stylesheet_action] as $page_stylesheet)
			{
				if(!empty($already_loaded[$page_stylesheet]))
				{
					continue;
				}

				if(strpos($page_stylesheet, 'css.php') !== false)
				{
					$stylesheet_url = $mybb->settings['bburl'] . '/' . $page_stylesheet;
				}
				else
				{
					$stylesheet_url = $mybb->get_asset_url($page_stylesheet);
					if (file_exists(MYBB_ROOT.$page_stylesheet))
					{
						$stylesheet_url .= "?t=".filemtime(MYBB_ROOT.$page_stylesheet);
					}
				}

				if($mybb->settings['minifycss'])
				{
					$stylesheet_url = str_replace('.css', '.min.css', $stylesheet_url);
				}

				if(strpos($page_stylesheet, 'css.php') !== false)
				{
					// We need some modification to get it working with the displayorder
					$query_string = parse_url($stylesheet_url, PHP_URL_QUERY);
					$id = (int) my_substr($query_string, 11);
					$query = $db->simple_select("themestylesheets", "name", "sid={$id}");
					$real_name = $db->fetch_field($query, "name");
					$theme_stylesheets[$real_name] = $id;
				}
				else
				{
					$theme_stylesheets[basename($page_stylesheet)] = "<link type=\"text/css\" rel=\"stylesheet\" href=\"{$stylesheet_url}\" />\n";
				}

				$already_loaded[$page_stylesheet] = 1;
			}
		}
	}
}
unset($actions);

$css_php_script_stylesheets = array();

if(!empty($theme_stylesheets) && is_array($theme['disporder']))
{
	foreach($theme['disporder'] as $style_name => $order)
	{
		if(!empty($theme_stylesheets[$style_name]))
		{
			if(is_int($theme_stylesheets[$style_name]))
			{
				$css_php_script_stylesheets[] = $theme_stylesheets[$style_name];
			}
			else
			{
				$stylesheets .= $theme_stylesheets[$style_name];
			}
		}
	}
}

if(!empty($css_php_script_stylesheets))
{
	$sheet = $mybb->settings['bburl'] . '/css.php?' . http_build_query(array(
		'stylesheet' => $css_php_script_stylesheets
		));

	$stylesheets .= "<link type=\"text/css\" rel=\"stylesheet\" href=\"{$sheet}\" />\n";
}

// Are we linking to a remote theme server?
if(my_validate_url($theme['imgdir']))
{
	// If a language directory for the current language exists within the theme - we use it
	if(!empty($mybb->user['language']))
	{
		$theme['imglangdir'] = $theme['imgdir'].'/'.$mybb->user['language'];
	}
	else
	{
		// Check if a custom language directory exists for this theme
		if(!empty($mybb->settings['bblanguage']))
		{
			$theme['imglangdir'] = $theme['imgdir'].'/'.$mybb->settings['bblanguage'];
		}
		// Otherwise, the image language directory is the same as the language directory for the theme
		else
		{
			$theme['imglangdir'] = $theme['imgdir'];
		}
	}
}
else
{
	$img_directory = $theme['imgdir'];

	if($mybb->settings['usecdn'] && !empty($mybb->settings['cdnpath']))
	{
		$img_directory = rtrim($mybb->settings['cdnpath'], '/') . '/' . ltrim($theme['imgdir'], '/');
	}

	if(!@is_dir($img_directory))
	{
		$theme['imgdir'] = 'images';
	}

	// If a language directory for the current language exists within the theme - we use it
	if(!empty($mybb->user['language']) && is_dir($img_directory.'/'.$mybb->user['language']))
	{
		$theme['imglangdir'] = $theme['imgdir'].'/'.$mybb->user['language'];
	}
	else
	{
		// Check if a custom language directory exists for this theme
		if(is_dir($img_directory.'/'.$mybb->settings['bblanguage']))
		{
			$theme['imglangdir'] = $theme['imgdir'].'/'.$mybb->settings['bblanguage'];
		}
		// Otherwise, the image language directory is the same as the language directory for the theme
		else
		{
			$theme['imglangdir'] = $theme['imgdir'];
		}
	}

	$theme['imgdir'] = $mybb->get_asset_url($theme['imgdir']);
	$theme['imglangdir'] = $mybb->get_asset_url($theme['imglangdir']);
}

// Theme logo - is it a relative URL to the forum root? Append bburl
if(!preg_match("#^(\.\.?(/|$)|([a-z0-9]+)://)#i", $theme['logo']) && substr($theme['logo'], 0, 1) != '/')
{
	$theme['logo'] = $mybb->get_asset_url($theme['logo']);
}

// Load Main Templates and Cached Templates
if(isset($templatelist))
{
	$templatelist .= ',';
}
else
{
	$templatelist = '';
}

$templatelist .= "headerinclude,header,footer,gobutton,htmldoctype,header_welcomeblock_member,header_welcomeblock_member_user,header_welcomeblock_member_moderator,header_welcomeblock_member_admin,error";
$templatelist .= ",global_pending_joinrequests,global_awaiting_activation,nav,nav_sep,nav_bit,nav_sep_active,nav_bit_active,footer_languageselect,footer_themeselect,global_unreadreports,footer_contactus";
$templatelist .= ",global_boardclosed_warning,global_bannedwarning,error_inline,error_inline_item,error_nopermission_loggedin,error_nopermission,global_pm_alert,header_menu_search,header_menu_portal,redirect,footer_languageselect_option";
$templatelist .= ",video_dailymotion_embed,video_facebook_embed,video_liveleak_embed,video_metacafe_embed,video_myspacetv_embed,video_mixer_embed,video_vimeo_embed,video_yahoo_embed,video_youtube_embed,debug_summary";
$templatelist .= ",smilieinsert_row,smilieinsert_row_empty,smilieinsert,smilieinsert_getmore,smilieinsert_smilie,global_board_offline_modal,footer_showteamlink,footer_themeselector,task_image,usercp_themeselector_option,php_warnings";
$templatelist .= ",mycode_code,mycode_email,mycode_img,mycode_php,mycode_quote_post,mycode_size_int,mycode_url,global_no_permission_modal,global_boardclosed_reason,nav_dropdown,global_remote_avatar_notice,global_modqueue,global_modqueue_notice";
$templatelist .= ",header_welcomeblock_member_buddy,header_welcomeblock_member_pms,header_welcomeblock_member_search,header_welcomeblock_guest,header_welcomeblock_guest_login_modal,header_welcomeblock_guest_login_modal_lockout";
$templatelist .= ",header_menu_calendar,header_menu_memberlist,global_dst_detection,header_quicksearch,smilie,modal,modal_button";
$templates->cache($db->escape_string($templatelist));

// Set the current date and time now
$datenow = my_date($mybb->settings['dateformat'], TIME_NOW, '', false);
$timenow = my_date($mybb->settings['timeformat'], TIME_NOW);
$lang->welcome_current_time = $lang->sprintf($lang->welcome_current_time, $datenow . $lang->comma . $timenow);

// Format the last visit date of this user appropriately
if(isset($mybb->user['lastvisit']))
{
	$lastvisit = my_date('relative', $mybb->user['lastvisit'], '', 2);
}
// Otherwise, they've never visited before
else
{
	$lastvisit = $lang->lastvisit_never;
}

$plugins->run_hooks('global_intermediate');

require_once MYBB_ROOT.'op/functions/op_functions.php';

if ($current_page == 'forumdisplay.php') {
	$g_forum_fid = $mybb->get_input('fid');
	$g_forum_oculto = '0'; 
	$g_forum_subisla = '0';
	$g_forum_parent_isla = '0';
	$g_forum_isla_rol = '0';

	$g_forum_fid_query = $db->query(" SELECT * FROM `mybb_forums` WHERE mybb_forums.fid = '$g_forum_fid'; ");
	while ($q = $db->fetch_array($g_forum_fid_query)) { $g_forum_oculto = $q['oculto']; $g_forum_subisla = $q['subisla']; $g_forum_parent_isla = $q['parent_isla']; $g_forum_isla_rol = $q['isla_rol']; }

}

$g_ultimos_post = '';
$g_ultimos_post_rol = '';
$g_ultimos_post_off = '';
$ultimos_post_count = 0;

$up_select = " SELECT th.tid, th.fid, th.subject, th.prefix, th.username, th.lastpost, th.lastposter, th.lastposteruid, th.uid, mybb_forums.name, mybb_usergroups.namestyle as namestyle FROM `mybb_threads` AS th INNER JOIN mybb_forums ON th.fid=mybb_forums.fid INNER JOIN mybb_users ON th.lastposteruid=mybb_users.uid INNER JOIN mybb_usergroups ON mybb_users.usergroup=mybb_usergroups.gid ";
$up_listas = array(
    'todo' => $up_select . "WHERE mybb_forums.pid != 27 AND mybb_forums.fid != 27 AND mybb_forums.parentlist NOT LIKE '%27,%' AND th.visible > 0 ORDER BY th.lastpost DESC LIMIT 20",
    // Paréntesis en el OR: antes se colaban temas ocultos/no aprobados del foro de rol.
    'rol'  => $up_select . "WHERE mybb_forums.pid != 27 AND mybb_forums.fid != 27 AND (mybb_forums.fid = 10 OR mybb_forums.parentlist LIKE '%10,%') AND th.visible > 0 ORDER BY th.lastpost DESC LIMIT 20",
    'off'  => $up_select . "WHERE mybb_forums.pid != 27 AND mybb_forums.fid != 27 AND mybb_forums.fid != 10 AND mybb_forums.parentlist NOT LIKE '%10,%' AND mybb_forums.parentlist NOT LIKE '%27,%' AND th.visible > 0 ORDER BY th.lastpost DESC LIMIT 20",
);
$up_filas = array();
$up_tids = array();
foreach ($up_listas as $up_lista => $up_sql) {
    $up_filas[$up_lista] = array();
    $up_query = $db->query($up_sql);
    while ($q = $db->fetch_array($up_query)) {
        $up_filas[$up_lista][] = $q;
        $up_tids[(int) $q['tid']] = true;
    }
}

// Último mensaje de cada tema listado, sólo si lleva máscara ([personajenpc] o [personajesecreto]):
// la lista debe mostrar el NPC o la identidad secreta, no la cuenta que lo escribió.
$up_mascaras = array(); // tid => array('tipo' => 'npc'|'secreta', ...)
if ($up_tids) {
    $up_in = implode(',', array_keys($up_tids));
    $up_q = $db->query("
        SELECT p.tid, p.uid, p.message
        FROM mybb_posts p
        INNER JOIN (SELECT tid, MAX(dateline) AS d FROM mybb_posts WHERE tid IN ({$up_in}) AND visible = 1 GROUP BY tid) ult
            ON ult.tid = p.tid AND ult.d = p.dateline
        WHERE p.visible = 1 AND (p.message LIKE '%[personajenpc=%' OR p.message LIKE '%[personajesecreto]%')
    ");
    $up_secretas = array();
    while ($p = $db->fetch_array($up_q)) {
        $up_npc = function_exists('op_npc_mascara_en') ? op_npc_mascara_en($p['message'], (int) $p['uid']) : null;
        if ($up_npc) {
            $up_mascaras[(int) $p['tid']] = array('tipo' => 'npc', 'nombre' => $up_npc['nombre'], 'uid' => (int) $p['uid']);
        } elseif (stripos($p['message'], '[personajesecreto]') !== false) {
            $up_mascaras[(int) $p['tid']] = array('tipo' => 'secreta', 'uid' => (int) $p['uid']);
            $up_secretas[(int) $p['uid']] = true;
        }
    }
    if ($up_secretas) {
        $up_q = $db->query("SELECT fid, nombre FROM mybb_op_fichas_secret WHERE secret_number = '1' AND fid IN (" . implode(',', array_keys($up_secretas)) . ")");
        $up_nombres_secretos = array();
        while ($s = $db->fetch_array($up_q)) { $up_nombres_secretos[(int) $s['fid']] = $s['nombre']; }
        foreach ($up_mascaras as $up_t => $up_m) {
            if ($up_m['tipo'] === 'secreta') {
                $up_nombre = trim((string) ($up_nombres_secretos[$up_m['uid']] ?? ''));
                $up_mascaras[$up_t]['nombre'] = $up_nombre !== '' ? $up_nombre : 'Personaje secreto';
            }
        }
    }
}

foreach ($up_filas as $up_lista => $up_rows) {
    $up_html = '';
    foreach ($up_rows as $q) {
        $up_tid = (int) $q['tid'];
        $up_fid = (int) $q['fid'];
        $up_titulo = htmlspecialchars_uni($q['subject']);
        $up_forum_name = htmlspecialchars_uni($q['name']);
        // La lista general sumaba 8 horas; las de rol/off no. Se mantiene tal cual.
        $up_lastpost = intval($q['lastpost']) + ($up_lista === 'todo' ? 3600 * 8 : 0);

        $up_thread_url = "/showthread.php?tid=$up_tid";
        $up_forum = "/forumdisplay.php?fid=$up_fid";

        if (isset($up_mascaras[$up_tid]) && $up_mascaras[$up_tid]['tipo'] === 'npc') {
            // Escrito como NPC oficial: su nombre y enlace al registro de NPCs.
            $up_autor = "<a href='/op/compas.php'><span>" . htmlspecialchars_uni($up_mascaras[$up_tid]['nombre']) . "</span></a>";
        } elseif (isset($up_mascaras[$up_tid]) && $up_mascaras[$up_tid]['tipo'] === 'secreta') {
            // Identidad secreta: su nombre, sin enlace (la ficha secreta sólo la ven staff y dueño).
            $up_autor = "<span>" . htmlspecialchars_uni($up_mascaras[$up_tid]['nombre']) . "</span>";
        } else {
            // Enlace al perfil de quien publicó el ÚLTIMO mensaje (rol/off enlazaban al autor del tema).
            $up_uid = (int) $q['lastposteruid'];
            $up_username_display = str_replace("{username}", htmlspecialchars_uni($q['lastposter']), $q['namestyle']);
            $up_autor = "<a href='/member.php?action=profile&uid=$up_uid'><span>$up_username_display</span></a>";
        }

        $up_fecha = date('d/m ', $up_lastpost);
        $up_hora = date('H:i ', $up_lastpost);

        $ultimos_post_count = $ultimos_post_count + 1;
        $up_bg_color = $ultimos_post_count % 2 ? '#ffe3a0' : '#fcecd2';
        $up_clase = $up_lista === 'todo' ? " class='username_bright'" : '';

        $up_html .= "
		<div class='ultimos_post_section' style=' font-family: moonGetHeavy; font-size: 9px; color: black; padding: 7px 24px; background-color: $up_bg_color; '>
			<a href='$up_thread_url'><span style='color: #ff7e00;'$up_clase>$up_titulo</span></a>
			$up_fecha publicado a las $up_hora por $up_autor En... 
			<a href='$up_forum'><span style='color: #ff7e00;'$up_clase>$up_forum_name</span></a>.
		</div>";
    }
    if ($up_lista === 'todo') $g_ultimos_post = $up_html;
    if ($up_lista === 'rol')  $g_ultimos_post_rol = $up_html;
    if ($up_lista === 'off')  $g_ultimos_post_off = $up_html;
}

$g_uid = $mybb->user['uid'];
$g_is_staff = false;
$g_is_narra = false;
$g_tiene_ficha = false;
$g_ficha = null;

// InicializaciÃ³n de variables condicionales de seguimiento (evita warnings en templates)
$g_crafteo_completo          = false;
$g_crafteo_en_curso          = false;
$g_creaciones_completo       = false;
$g_creaciones_en_curso       = false;
$g_entrenamiento_completo    = false;
$g_entrenamiento_en_curso    = false;
$g_entrenamiento_tecnica_completo = false;
$g_entrenamiento_tecnica_en_curso = false;
$g_oficio_completo           = false;
$g_oficio_en_curso           = false;
$g_recompensa_completa       = false;
$g_recompensa_en_curso       = false;
$g_recompensa_pendiente      = false;
$g_uiid                      = $mybb->user['uid']; // alias por typo en template ($g_uiid â†’ $g_uid)

$banner_number = rand(1, 56);
$banner_hentai_number = rand(1, 12);
$banner_sabias_que = rand(1, 3);
$g_enable_hentai = 0;
$g_sabiasque = null;

$tiempo_entreno = 0;
$tiempo_tecnicas = 0;
$tiempo_crafteo = 0;
$tiempo_oficio = 0;
$tiempo_creaciones = 0;

$g_sabiasque_query = $db->query(" SELECT * FROM mybb_op_sabiasque WHERE tipo='$banner_sabias_que' ORDER BY RAND() LIMIT 1");
while ($q = $db->fetch_array($g_sabiasque_query)) { $g_sabiasque = $q; }

if ($g_uid != 0) {
	$query_hentai = $db->query("
		SELECT * FROM mybb_op_hentai WHERE uid='$g_uid'
	");

	while ($q = $db->fetch_array($query_hentai)) {
		$g_enable_hentai = $q['enable_hentai'];
	}

	$g_ficha_query = $db->query(" SELECT * FROM mybb_op_fichas WHERE fid='$g_uid' ");

	while ($q = $db->fetch_array($g_ficha_query)) { $g_tiene_ficha = true; $g_ficha = $q; }

	if ($g_tiene_ficha) {
			// Revisar entrenamientos y misiones en curso
		$g_query_user_crafteo = $db->query("
			SELECT * FROM mybb_op_crafteo_usuarios WHERE uid='$g_uid'
		");

		while ($e = $db->fetch_array($g_query_user_crafteo)) {
			$efecto = 1;
			$time_now = time();
			
			$crafteo_duracion = intval($e['duracion']);
			$extra_time = $crafteo_duracion - ($crafteo_duracion * (1 / $efecto)); 

			$tiempo_crafteo = intval($e['timestamp_end'] - $extra_time) * 1000;
			$tid = $e['tid'] ?? null;

			if (time() > (intval($e['timestamp_end']) - $extra_time)) {
				$g_crafteo_completo = true;
			} else {
				$g_crafteo_en_curso = true;
			}
		}

		// ---

		$g_query_user_creaciones = $db->query("
			SELECT * FROM mybb_op_creacion_usuarios WHERE uid='$g_uid'
		");

		while ($e = $db->fetch_array($g_query_user_creaciones)) {
			$efecto = 1;
			$time_now = time();
			
			$creaciones_duracion = intval($e['duracion']);
			$extra_time = $creaciones_duracion - ($creaciones_duracion * (1 / $efecto)); 

			$tiempo_creaciones = intval($e['timestamp_end'] - $extra_time) * 1000;
			$tid = $e['tid'] ?? null;

			if (time() > (intval($e['timestamp_end']) - $extra_time)) {
				$g_creaciones_completo = true;
			} else {
				$g_creaciones_en_curso = true;
			}
		}

		$g_query_user_entrenamientos = $db->query("
			SELECT * FROM mybb_op_entrenamientos_usuarios WHERE uid='$g_uid'
		");

		while ($e = $db->fetch_array($g_query_user_entrenamientos)) {
			$efecto = 1;
			$time_now = time();
			
			$entrenamiento_duracion = intval($e['duracion']);
			$extra_time = $entrenamiento_duracion - ($entrenamiento_duracion * (1 / $efecto)); 

			$tiempo_entreno = intval($e['timestamp_end'] - $extra_time) * 1000;
			$tid = $e['tid'] ?? null;

			if (time() > (intval($e['timestamp_end']) - $extra_time)) {
				$g_entrenamiento_completo = true;
			} else {
				$g_entrenamiento_en_curso = true;
			}
		}

		$g_query_user_oficios = $db->query("
			SELECT * FROM mybb_op_oficios_usuarios WHERE uid='$g_uid'
		");

		while ($e = $db->fetch_array($g_query_user_oficios)) {
			$efecto = 1;
			$time_now = time();

			$oficio_duracion = intval($e['duracion']);
			$extra_time = $oficio_duracion - ($oficio_duracion * (1 / $efecto)); 

			$tiempo_oficio = intval($e['timestamp_end'] - $extra_time) * 1000;
			$tid = $e['tid'] ?? null;

			if (time() > (intval($e['timestamp_end']) - $extra_time)) {
				$g_oficio_completo = true;
			} else {
				$g_oficio_en_curso = true;
			}
		}

		$g_query_user_tecnicas = $db->query("
			SELECT * FROM mybb_op_tecnicas_usuarios WHERE uid='$g_uid'
		");

		while ($e = $db->fetch_array($g_query_user_tecnicas)) {
			$efecto = 1;
			$time_now = time();
			
			$tecnica_duracion = intval($e['duracion']);
			$extra_time = $tecnica_duracion - ($tecnica_duracion * (1 / $efecto)); 

			$tiempo_tecnicas = intval($e['tiempo_finaliza'] - $extra_time) * 1000;
			$tid = $e['tid'] ?? null;

			if (time() > (intval($e['tiempo_finaliza']) - $extra_time)) {
				$g_entrenamiento_tecnica_completo = true;
			} else {
				$g_entrenamiento_tecnica_en_curso = true;
			}
		}

		// Revisar recompensa completada
		$g_two_days = 2 * 24 * 3600;
		$g_last_two_days = time() - $g_two_days;
		$g_should_accept = true;
		$g_days_count = 0;
		$g_time_to_accept = 0;
		$g_query_recompensa_actual = $db->query("
			SELECT * FROM mybb_op_recompensas_usuarios WHERE uid='$g_uid'
		");

		while ($q = $db->fetch_array($g_query_recompensa_actual)) {
			$g_days_count = $q['dia']; 
			$g_last_two_days = $q['tiempo'] - $g_two_days;
			$g_should_accept = time() > $q['tiempo'];
			$g_time_to_accept = $q['tiempo'] - time();
		}

		$g_query_posts = $db->query("
			SELECT p.dateline as post_date FROM mybb_posts as p 
			INNER JOIN mybb_threads as t ON p.tid = t.tid 
			INNER JOIN mybb_forums as f ON t.fid = f.fid 
			WHERE p.dateline > $g_last_two_days
			AND (f.parentlist LIKE '10,%' OR f.parentlist LIKE '%246,%' OR t.tid = '3544')
			AND p.uid = '$g_uid'
			AND p.visible = 1
			ORDER BY p.dateline ASC
		");
	
		$tiempo_recompensas = 0;
		$g_posts_counter = 0;

		while ($q = $db->fetch_array($g_query_posts)) {
			$g_posts_counter = $g_posts_counter + 1;
		}

		if ($g_posts_counter < 1 && $g_days_count > 0 && !$g_should_accept) {
			// time to write the two posts before it can be claimed again or it expires
			$tiempo_recompensas = $g_time_to_accept;
			$g_recompensa_en_curso = true;
		}

		if ($g_posts_counter >= 1 && $g_should_accept) {
			$g_recompensa_completa = true;
		}

		if ($g_posts_counter >= 1 && !$g_should_accept) {
			$tiempo_recompensas = $g_time_to_accept;
			$g_recompensa_pendiente = true;
		}

	}
}




if (is_narra($g_uid)) {
	$g_is_narra = true;
}

if (is_staff($g_uid) || is_mod($g_uid) || is_user($g_uid)) {
	$g_is_staff = true;
	$g_query_peticiones = $db->query("
		SELECT count(*) as numero_de_peticiones FROM `mybb_op_peticiones` WHERE resuelto=0 AND categoria != 'programacion'
	");
	$g_query_peticiones_bug = $db->query("
		SELECT count(*) as numero_de_peticiones FROM `mybb_op_peticiones` WHERE resuelto=0 AND categoria = 'programacion'
	");
	$g_query_peticiones_avisos = $db->query("
		SELECT count(*) as numero_de_peticiones FROM `mybb_op_avisos` WHERE resuelto=0
	");
	$g_query_fichas_en_cola = $db->query("
		SELECT count(*) as fichas_en_cola FROM `mybb_op_fichas` WHERE aprobada_por = 'sin_aprobar'
	");

	$query_total_creaciones_sin_moderar = $db->query("
		SELECT COUNT(*) as total_creaciones FROM mybb_threads as t
		INNER JOIN mybb_forums as f ON t.fid = f.fid 
		AND f.fid = 8 AND t.closed = 0
		AND t.uid = t.lastposteruid
		AND t.visible = 1
		AND t.tid != 97
		ORDER BY t.lastpost ASC
	");

	$query_total_creaciones_pendientes = $db->query("
		SELECT COUNT(*) as total_creaciones FROM mybb_threads as t
		INNER JOIN mybb_forums as f ON t.fid = f.fid 
		AND f.fid = 8 AND t.closed = 0
		AND t.uid = t.lastposteruid
		AND t.visible = 1
		AND t.replies > 0
		AND t.tid != 97
		ORDER BY t.lastpost ASC
	");


	$g_peticiones = 0;
	$g_peticiones_bug = 0;
	$g_peticiones_avisos = 0;
	$g_fichas_en_cola = 0;
	$g_total_creaciones_sin_moderar = 0;
	$g_total_creaciones_pendientes = 0;

	while ($q = $db->fetch_array($g_query_peticiones)) {
		$g_peticiones = $q['numero_de_peticiones'];
	}

	while ($q = $db->fetch_array($g_query_peticiones_bug)) {
		$g_peticiones_bug = $q['numero_de_peticiones'];
	}

	while ($q = $db->fetch_array($g_query_peticiones_avisos)) {
		$g_peticiones_avisos = $q['numero_de_peticiones'];
	}

	while ($q = $db->fetch_array($g_query_fichas_en_cola)) {
		$g_fichas_en_cola = $q['fichas_en_cola'];
	}

	while ($q = $db->fetch_array($query_total_creaciones_sin_moderar)) {
		$g_total_creaciones_sin_moderar = $q['total_creaciones'];
	}

	while ($q = $db->fetch_array($query_total_creaciones_pendientes)) {
		$g_total_creaciones_pendientes = $q['total_creaciones'];
	}
}

// Contador de aventuras del panel "Pendientes por resolver" (staff y narradores).
// Mismo criterio que opg_av_resumen_consola(): solicitudes en revisión (estado 0)
// y entregas pendientes (normales + autonarradas sin pagar).
$g_aventuras_revision = 0;
$g_aventuras_entregas = 0;
$g_aventuras_pendientes = 0;
if ($g_is_staff || $g_is_narra) {
	if ($db->table_exists('op_peticionAventuras')) {
		$g_av_q = $db->query("SELECT COUNT(*) AS n FROM " . TABLE_PREFIX . "op_peticionAventuras WHERE estado = 0");
		$g_aventuras_revision = (int)$db->fetch_field($g_av_q, 'n');
	}
	if ($db->table_exists('op_aventuras_entregas')) {
		$g_av_q = $db->query("SELECT COUNT(*) AS n FROM " . TABLE_PREFIX . "op_aventuras_entregas WHERE estado = 'pendiente'");
		$g_aventuras_entregas += (int)$db->fetch_field($g_av_q, 'n');
	}
	if ($db->table_exists('op_aventuras_autonarradas')) {
		$g_av_q = $db->query("SELECT COUNT(*) AS n FROM " . TABLE_PREFIX . "op_aventuras_autonarradas WHERE entregada_at IS NOT NULL AND estado_pago <> 'aplicado'");
		$g_aventuras_entregas += (int)$db->fetch_field($g_av_q, 'n');
	}
	$g_aventuras_pendientes = $g_aventuras_revision + $g_aventuras_entregas;
}

// If the board is closed and we have a usergroup allowed to view the board when closed, then show board closed warning
$bbclosedwarning = '';
if($mybb->settings['boardclosed'] == 1 && $mybb->usergroup['canviewboardclosed'] == 1)
{
	eval('$bbclosedwarning = "'.$templates->get('global_boardclosed_warning').'";');
}

// Prepare the main templates for use
$admincplink = $modcplink = $usercplink = '';

// Load appropriate welcome block for the current logged in user
if($mybb->user['uid'] != 0)
{
	// User can access the admin cp and we're not hiding admin cp links, fetch it
	if($mybb->usergroup['cancp'] == 1 && $mybb->config['hide_admin_links'] != 1)
	{
		$admin_dir = $config['admin_dir'];
		eval('$admincplink = "'.$templates->get('header_welcomeblock_member_admin').'";');
	}

	if($mybb->usergroup['canmodcp'] == 1)
	{
		eval('$modcplink = "'.$templates->get('header_welcomeblock_member_moderator').'";');
	}

	if($mybb->usergroup['canusercp'] == 1)
	{
		eval('$usercplink = "'.$templates->get('header_welcomeblock_member_user').'";');
	}

	// Format the welcome back message
	$lang->welcome_back = $lang->sprintf($lang->welcome_back, build_profile_link(htmlspecialchars_uni($mybb->user['username']), $mybb->user['uid']), $lastvisit);

	$buddylink = $searchlink = $pmslink = '';

	if(!empty($mybb->user['buddylist']))
	{
		eval('$buddylink = "' . $templates->get('header_welcomeblock_member_buddy') . '";');
	}

	if($mybb->usergroup['cansearch'] == 1)
	{
		eval('$searchlink = "'.$templates->get('header_welcomeblock_member_search').'";');
	}

	// Tell the user their PM usage
	if($mybb->settings['enablepms'] != 0 && $mybb->usergroup['canusepms'] == 1)
	{
		$lang->welcome_pms_usage = $lang->sprintf($lang->welcome_pms_usage, my_number_format($mybb->user['pms_unread']), my_number_format($mybb->user['pms_total']));

		eval('$pmslink = "'.$templates->get('header_welcomeblock_member_pms').'";');
	}

	eval('$welcomeblock = "'.$templates->get('header_welcomeblock_member').'";');
}
// Otherwise, we have a guest
else
{
	switch($mybb->settings['username_method'])
	{
		case 0:
			$login_username = $lang->login_username;
			break;
		case 1:
			$login_username = $lang->login_username1;
			break;
		case 2:
			$login_username = $lang->login_username2;
			break;
		default:
			$login_username = $lang->login_username;
			break;
	}

	if(!empty($mybb->cookies['lockoutexpiry']))
	{
		$secsleft = (int)($mybb->cookies['lockoutexpiry'] - TIME_NOW);
		$hoursleft = floor($secsleft / 3600);
		$minsleft = floor(($secsleft / 60) % 60);
		$secsleft = floor($secsleft % 60);

		$lang->failed_login_wait = $lang->sprintf($lang->failed_login_wait, $hoursleft, $minsleft, $secsleft);

		eval('$loginform = "'.$templates->get('header_welcomeblock_guest_login_modal_lockout').'";');
	}
	else
	{
		eval('$loginform = "'.$templates->get('header_welcomeblock_guest_login_modal').'";');
	}

	eval('$welcomeblock = "'.$templates->get('header_welcomeblock_guest').'";');
}

// Display menu links and quick search if user has permission
$menu_search = $menu_memberlist = $menu_portal = $menu_calendar = $quicksearch = '';
if($mybb->usergroup['cansearch'] == 1)
{
	eval('$menu_search = "'.$templates->get('header_menu_search').'";');
	eval('$quicksearch = "'.$templates->get('header_quicksearch').'";');
}

if($mybb->settings['enablememberlist'] == 1 && $mybb->usergroup['canviewmemberlist'] == 1)
{
	eval('$menu_memberlist = "'.$templates->get('header_menu_memberlist').'";');
}

if($mybb->settings['enablecalendar'] == 1 && $mybb->usergroup['canviewcalendar'] == 1)
{
	eval('$menu_calendar = "'.$templates->get('header_menu_calendar').'";');
}

if($mybb->settings['portal'] == 1)
{
	eval('$menu_portal = "'.$templates->get('header_menu_portal').'";');
}

// See if there are any pending join requests for group leaders
$pending_joinrequests = '';
$groupleaders = $cache->read('groupleaders');
if($mybb->user['uid'] != 0 && is_array($groupleaders) && array_key_exists($mybb->user['uid'], $groupleaders))
{
	$groupleader = $groupleaders[$mybb->user['uid']];
	$showjoinnotice = false;

	$gids = "'0'";
	foreach($groupleader as $user)
	{
		if($user['canmanagerequests'] != 1)
		{
			continue;
		}

		$user['gid'] = (int)$user['gid'];

		if(!empty($groupscache[$user['gid']]['type']) && $groupscache[$user['gid']]['type'] == 4)
		{
			$showjoinnotice = true;
			$gids .= ",'{$user['gid']}'";
		}
	}

	if($showjoinnotice)
	{
		$query = $db->simple_select('joinrequests', 'COUNT(uid) as total', "gid IN ({$gids}) AND invite='0'");
		$total_joinrequests = $db->fetch_field($query, 'total');

		if($total_joinrequests > 0)
		{
			if($total_joinrequests == 1)
			{
				$lang->pending_joinrequests = $lang->pending_joinrequest;
			}
			else
			{
				$lang->pending_joinrequests = $lang->sprintf($lang->pending_joinrequests, my_number_format($total_joinrequests));
			}

			eval('$pending_joinrequests = "'.$templates->get('global_pending_joinrequests').'";');
		}
	}
}

$modnotice = '';
$moderation_queue = array();
$can_access_moderationqueue = false;

// This user is a moderator, super moderator or administrator
if($mybb->usergroup['cancp'] == 1 || ($mybb->user['ismoderator'] && $mybb->usergroup['canmodcp'] == 1 && $mybb->usergroup['canmanagereportedcontent'] == 1))
{
	// Only worth checking if we are here because we have ACP permissions and the other condition fails
	if($mybb->usergroup['cancp'] == 1 && !($mybb->user['ismoderator'] && $mybb->usergroup['canmodcp'] == 1 && $mybb->usergroup['canmanagereportedcontent'] == 1))
	{
		// First we check if the user's a super admin: if yes, we don't care about permissions
		$can_access_moderationqueue = true;
		$is_super_admin = is_super_admin($mybb->user['uid']);
		if(!$is_super_admin)
		{
			// Include admin functions
			if(!file_exists(MYBB_ROOT.$mybb->config['admin_dir']."/inc/functions.php"))
			{
				$can_access_moderationqueue = false;
			}

			require_once MYBB_ROOT.$mybb->config['admin_dir']."/inc/functions.php";

			// Verify if we have permissions to access forum-moderation_queue
			require_once MYBB_ROOT.$mybb->config['admin_dir']."/modules/forum/module_meta.php";
			if(function_exists("forum_admin_permissions"))
			{
				// Get admin permissions
				$adminperms = get_admin_permissions($mybb->user['uid']);

				$permissions = forum_admin_permissions();
				if(array_key_exists('moderation_queue', $permissions['permissions']) && $adminperms['forum']['moderation_queue'] != 1)
				{
					$can_access_moderationqueue = false;
				}
			}
		}
	}
	else
	{
		$can_access_moderationqueue = false;
	}

	if($can_access_moderationqueue || ($mybb->user['ismoderator'] && $mybb->usergroup['canmodcp'] == 1 && $mybb->usergroup['canmanagereportedcontent'] == 1))
	{
		// Read the reported content cache
		$reported = $cache->read('reportedcontent');

		// 0 or more reported items currently exist
		if($reported['unread'] > 0)
		{
			// We want to avoid one extra query for users that can moderate any forum
			if($mybb->usergroup['cancp'] || $mybb->usergroup['issupermod'])
			{
				$unread = (int)$reported['unread'];
			}
			else
			{
				$unread = 0;
				$query = $db->simple_select('reportedcontent', 'id3', "reportstatus='0' AND (type = 'post' OR type = '')");

				while($fid = $db->fetch_field($query, 'id3'))
				{
					if(is_moderator($fid, "canmanagereportedposts"))
					{
						++$unread;
					}
				}
			}

			if($unread > 0)
			{
				if($unread == 1)
				{
					$lang->unread_reports = $lang->unread_report;
				}
				else
				{
					$lang->unread_reports = $lang->sprintf($lang->unread_reports, my_number_format($unread));
				}

				eval('$moderation_queue[] = "'.$templates->get('global_unreadreports', 1, 0).'";');
			}
		}
	}
}

// Get awaiting moderation queue stats, except if the page is editpost.php,
// because that page can make changes - (un)approving attachments, or deleting
// unapproved attachments - that would invalidate anything generated here.
// Just leave this queue notification blank for editpost.php.
if(!(defined('THIS_SCRIPT') && THIS_SCRIPT == 'editpost.php') && ($can_access_moderationqueue || ($mybb->user['ismoderator'] && $mybb->usergroup['canmodcp'] == 1 && $mybb->usergroup['canmanagemodqueue'] == 1)))
{
	$unapproved_posts = $unapproved_threads = 0;
	$query = $db->simple_select("posts", "replyto", "visible = 0");
	while($unapproved = $db->fetch_array($query))
	{
		if($unapproved["replyto"] == 0){
			$unapproved_threads++;
		} else {
			$unapproved_posts++;
		}
	}

	$query = $db->simple_select("attachments", "COUNT(aid) AS unapprovedattachments", "visible=0");
	$unapproved_attachments = $db->fetch_field($query, "unapprovedattachments");

	$modqueue_types = array('threads', 'posts', 'attachments');

	foreach($modqueue_types as $modqueue_type)
	{
		if(!empty(${'unapproved_'.$modqueue_type}))
		{
			if(${'unapproved_'.$modqueue_type} == 1)
			{
				$modqueue_message = $lang->{'unapproved_'.substr($modqueue_type, 0, -1)};
			}
			else
			{
				$modqueue_message = $lang->sprintf($lang->{'unapproved_'.$modqueue_type}, my_number_format(${'unapproved_'.$modqueue_type}));
			}

			eval('$moderation_queue[] = "'.$templates->get('global_modqueue', 1, 0).'";');
		}
	}
}

if(!empty($moderation_queue))
{
	$moderation_queue_last = array_pop($moderation_queue);
	if(empty($moderation_queue))
	{
		$moderation_queue = $moderation_queue_last;
	}
	else
	{
		$moderation_queue = implode($lang->comma, $moderation_queue).' '.$lang->and.' '.$moderation_queue_last;
	}
	$moderation_queue = $lang->sprintf($lang->mod_notice, $moderation_queue);

	eval('$modnotice = "'.$templates->get('global_modqueue_notice').'";');
}

// Got a character set?
$charset = 'UTF-8';
if(isset($lang->settings['charset']) && $lang->settings['charset'])
{
	$charset = $lang->settings['charset'];
}

// Is this user apart of a banned group?
$bannedwarning = '';
if($mybb->usergroup['isbannedgroup'] == 1)
{
	// Format their ban lift date and reason appropriately
	if(!empty($mybb->user['banned']))
	{
		if(!empty($mybb->user['banlifted']))
		{
			$banlift = my_date('normal', $mybb->user['banlifted']);
		}
		else
		{
			$banlift = $lang->banned_lifted_never;
		}
	}
	else
	{
		$banlift = $lang->unknown;
	}

	if(!empty($mybb->user['banreason']))
	{
		$reason = htmlspecialchars_uni($mybb->user['banreason']);
	}
	else
	{
		$reason = $lang->unknown;
	}

	// Display a nice warning to the user
	eval('$bannedwarning = "'.$templates->get('global_bannedwarning').'";');
}

$lang->ajax_loading = str_replace("'", "\\'", $lang->ajax_loading);

// Check if this user has a new private message.
$pm_notice = '';
if(isset($mybb->user['pmnotice']) && $mybb->user['pmnotice'] == 2 && $mybb->user['pms_unread'] > 0 && $mybb->settings['enablepms'] != 0 && $mybb->usergroup['canusepms'] != 0 && $mybb->usergroup['canview'] != 0 && ($current_page != "private.php" || $mybb->get_input('action') != "read"))
{
	if(!isset($parser))
	{
		require_once MYBB_ROOT.'inc/class_parser.php';
		$parser = new postParser;
	}

	$query = $db->query("
		SELECT pm.subject, pm.pmid, fu.username AS fromusername, fu.uid AS fromuid
		FROM ".TABLE_PREFIX."privatemessages pm
		LEFT JOIN ".TABLE_PREFIX."users fu on (fu.uid=pm.fromid)
		WHERE pm.folder = '1' AND pm.uid = '{$mybb->user['uid']}' AND pm.status = '0'
		ORDER BY pm.dateline DESC
		LIMIT 1
	");

	$pm = $db->fetch_array($query);
	$pm['subject'] = $parser->parse_badwords($pm['subject']);

	if($pm['fromuid'] == 0)
	{
		$pm['fromusername'] = $lang->mybb_engine;
		$user_text = $pm['fromusername'];
	}
	else
	{
		$pm['fromusername'] = htmlspecialchars_uni($pm['fromusername']);
		$user_text = build_profile_link($pm['fromusername'], $pm['fromuid']);
	}

	if($mybb->user['pms_unread'] == 1)
	{
		$privatemessage_text = $lang->sprintf($lang->newpm_notice_one, $user_text, $mybb->settings['bburl'], $pm['pmid'], htmlspecialchars_uni($pm['subject']));
	}
	else
	{
		$privatemessage_text = $lang->sprintf($lang->newpm_notice_multiple, $mybb->user['pms_unread'], $user_text, $mybb->settings['bburl'], $pm['pmid'], htmlspecialchars_uni($pm['subject']));
	}
	eval('$pm_notice = "'.$templates->get('global_pm_alert').'";');
}

$remote_avatar_notice = '';
if(isset($mybb->user['avatartype']) && ($mybb->user['avatartype'] === 'remote' || $mybb->user['avatartype'] === 'gravatar') && !$mybb->settings['allowremoteavatars'])
{
	eval('$remote_avatar_notice = "'.$templates->get('global_remote_avatar_notice').'";');
}

$awaitingusers = '';
if($mybb->settings['awactialert'] == 1 && $mybb->usergroup['cancp'] == 1)
{
	$awaitingusers = $cache->read('awaitingactivation');

	if(isset($awaitingusers['time']) && $awaitingusers['time'] + 86400 < TIME_NOW)
	{
		$cache->update_awaitingactivation();
		$awaitingusers = $cache->read('awaitingactivation');
	}

	if(!empty($awaitingusers['users']))
	{
		$awaitingusers = (int)$awaitingusers['users'];
	}
	else
	{
		$awaitingusers = 0;
	}

	if($awaitingusers < 1)
	{
		$awaitingusers = 0;
	}
	else
	{
		$awaitingusers = my_number_format($awaitingusers);
	}

	if($awaitingusers > 0)
	{
		if($awaitingusers == 1)
		{
			$awaiting_message = $lang->awaiting_message_single;
		}
		else
		{
			$awaiting_message = $lang->sprintf($lang->awaiting_message_plural, $awaitingusers);
		}

		if($admincplink)
		{
			$awaiting_message .= $lang->sprintf($lang->awaiting_message_link, $mybb->settings['bburl'], $admin_dir);
		}

		eval('$awaitingusers = "'.$templates->get('global_awaiting_activation').'";');
	}
	else
	{
		$awaitingusers = '';
	}
}

$jsTemplates = array();
foreach (array('modal', 'modal_button') as $template) {
	eval('$jsTemplates["'.$template.'"] = "'.$templates->get($template, 1, 0).'";');
	$jsTemplates[$template] = str_replace(array("\n","\r"), array("\\\n", ""), addslashes($jsTemplates[$template]));
}

// Safety init: variables de plugins que pueden no estar seteadas (accountswitcher, etc.)
if (!isset($as_header_dropdown)) $as_header_dropdown = '';
if (!isset($pm_switch_notice))   $pm_switch_notice   = '';
if (!isset($loginform))          $loginform          = '';

// Set up some of the default templates
eval('$headerinclude = "'.$templates->get('headerinclude').'";');
eval('$gobutton = "'.$templates->get('gobutton').'";');
eval('$htmldoctype = "'.$templates->get('htmldoctype', 1, 0).'";');
eval('$header = "'.$templates->get('header').'";');

$copy_year = my_date('Y', TIME_NOW);

// Are we showing version numbers in the footer?
$mybbversion = '';
if($mybb->settings['showvernum'] == 1)
{
	$mybbversion = ' '.$mybb->version;
}

// Check to see if we have any tasks to run
$task_image = '';
$task_cache = $cache->read('tasks');
if(!$task_cache['nextrun'])
{
	$task_cache['nextrun'] = TIME_NOW;
}

if($task_cache['nextrun'] <= TIME_NOW)
{
	eval("\$task_image = \"".$templates->get("task_image")."\";");
}

// Post code
$post_code_string = '';
if($mybb->user['uid'])
{
	$post_code_string = '&amp;my_post_key='.$mybb->post_code;
}

// Are we showing the quick language selection box?
$lang_select = $lang_options = '';
if($mybb->settings['showlanguageselect'] != 0)
{
	$languages = $lang->get_languages();

	if(count($languages) > 1)
	{
		foreach($languages as $key => $language)
		{
			$language = htmlspecialchars_uni($language);

			// Current language matches
			if($lang->language == $key)
			{
				$selected = " selected=\"selected\"";
			}
			else
			{
				$selected = '';
			}

			eval('$lang_options .= "'.$templates->get('footer_languageselect_option').'";');
		}

		$lang_redirect_url = get_current_location(true, 'language');
		eval('$lang_select = "'.$templates->get('footer_languageselect').'";');
	}
}

// Are we showing the quick theme selection box?
$theme_select = $theme_options = '';
if($mybb->settings['showthemeselect'] != 0)
{
	if(isset($mybb->user['style']))
	{
		$selected = $mybb->user['style'];
	}
	else
	{
		$selected = -1;
	}

	$theme_options = build_theme_select("theme", $selected, 0, '', false, true);

	if(!empty($theme_options))
	{
		$theme_redirect_url = get_current_location(true, 'theme');
		eval('$theme_select = "'.$templates->get('footer_themeselect').'";');
	}
}

$showteamlink = '';
if($mybb->settings['enableshowteam'] != 0)
{
	eval('$showteamlink = "'.$templates->get('footer_showteamlink').'";');
}

// If we use the contact form, show 'Contact Us' link when appropriate
$contact_us = '';
if(($mybb->settings['contactlink'] == "contact.php" && $mybb->settings['contact'] == 1 && ($mybb->settings['contact_guests'] != 1 && $mybb->user['uid'] == 0 || $mybb->user['uid'] > 0)) || $mybb->settings['contactlink'] != "contact.php")
{
	if(!my_validate_url($mybb->settings['contactlink'], true) && my_substr($mybb->settings['contactlink'], 0, 7) != 'mailto:')
	{
		$mybb->settings['contactlink'] = $mybb->settings['bburl'].'/'.$mybb->settings['contactlink'];
	}

	eval('$contact_us = "'.$templates->get('footer_contactus').'";');
}

// DST Auto detection enabled?
$auto_dst_detection = '';
if($mybb->user['uid'] > 0 && $mybb->user['dstcorrection'] == 2)
{
	$timezone = (float)$mybb->user['timezone'] + $mybb->user['dst'];
	eval('$auto_dst_detection = "'.$templates->get('global_dst_detection').'";');
}

eval('$footer = "'.$templates->get('footer').'";');

// Add our main parts to the navigation
$navbits = array();
$navbits[0]['name'] = $mybb->settings['bbname_orig'];
$navbits[0]['url'] = $mybb->settings['bburl'].'/index.php';

// Set the link to the archive.
$archive_url = build_archive_link();

// Check banned ip addresses
if(is_banned_ip($session->ipaddress, true))
{
	if($mybb->user['uid'])
	{
		$db->delete_query('sessions', "ip = ".$db->escape_binary($session->packedip)." OR uid='{$mybb->user['uid']}'");
	}
	else
	{
		$db->delete_query('sessions', "ip = ".$db->escape_binary($session->packedip));
	}
	error($lang->error_banned);
}

$closed_bypass = array(
	'member.php' => array(
		'login',
		'do_login',
		'logout',
	),
	'captcha.php',
	'contact.php',
);

// If the board is closed, the user is not an administrator and they're not trying to login, show the board closed message
if(
	$mybb->settings['boardclosed'] == 1 &&
	$mybb->usergroup['canviewboardclosed'] != 1 &&
	!in_array($current_page, $closed_bypass) &&
	!(
		isset($closed_bypass[$current_page]) &&
		in_array($mybb->get_input('action'), $closed_bypass[$current_page])
	)
)
{
	// Show error
	if(!$mybb->settings['boardclosed_reason'])
	{
		$mybb->settings['boardclosed_reason'] = $lang->boardclosed_reason;
	}

	eval('$reason = "'.$templates->get('global_boardclosed_reason').'";');
	$lang->error_boardclosed .= $reason;

	if(!$mybb->get_input('modal'))
	{
		error($lang->error_boardclosed);
	}
	else
	{
		$output = '';
		eval('$output = "'.$templates->get('global_board_offline_modal', 1, 0).'";');
		echo($output);
	}
	exit;
}

$force_bypass = array(
	'member.php' => array(
		'login',
		'do_login',
		'logout',
		'register',
		'do_register',
		'lostpw',
		'do_lostpw',
		'activate',
		'resendactivation',
		'do_resendactivation',
		'resetpassword',
	),
	'captcha.php',
	'contact.php',
);

// If the board forces user to login/register, and the user is a guest, show the force login message
if(
	$mybb->settings['forcelogin'] == 1 &&
	$mybb->user['uid'] == 0 &&
	!in_array($current_page, $force_bypass) &&
	!(
		isset($force_bypass[$current_page]) &&
		in_array($mybb->get_input('action'), $force_bypass[$current_page])
	)
)
{
	// Show error
	error_no_permission();
	exit;
}

// Load Limiting
if($mybb->usergroup['cancp'] != 1 && $mybb->settings['load'] > 0 && ($load = get_server_load()) && $load != $lang->unknown && $load > $mybb->settings['load'])
{
	// User is not an administrator and the load limit is higher than the limit, show an error
	error($lang->error_loadlimit);
}

// If there is a valid referrer in the URL, cookie it
if(!$mybb->user['uid'] && $mybb->settings['usereferrals'] == 1 && (isset($mybb->input['referrer']) || isset($mybb->input['referrername'])))
{
	if(isset($mybb->input['referrername']))
	{
		$condition = "username = '".$db->escape_string($mybb->get_input('referrername'))."'";
	}
	else
	{
		$condition = "uid = '".$mybb->get_input('referrer', MyBB::INPUT_INT)."'";
	}

	$query = $db->simple_select('users', 'uid', $condition, array('limit' => 1));
	$referrer = $db->fetch_array($query);

	if(!empty($referrer) && $referrer['uid'])
	{
		my_setcookie('mybb[referrer]', $referrer['uid']);
	}
}

$output = '';
$notallowed = false;
if($mybb->usergroup['canview'] != 1)
{
	// Check pages allowable even when not allowed to view board
	if(defined('ALLOWABLE_PAGE'))
	{
		if(is_string(ALLOWABLE_PAGE))
		{
			$allowable_actions = explode(',', ALLOWABLE_PAGE);
			if(!in_array($mybb->get_input('action'), $allowable_actions))
			{
				$notallowed = true;
			}

			unset($allowable_actions);
		}
		else if(ALLOWABLE_PAGE !== 1)
		{
			$notallowed = true;
		}
	}
	else
	{
		$notallowed = true;
	}

	if($notallowed == true)
	{
		if(!$mybb->get_input('modal'))
		{
			error_no_permission();
		}
		else
		{
			eval('$output = "'.$templates->get('global_no_permission_modal', 1, 0).'";');
			echo($output);
			exit;
		}
	}
}

// Find out if this user of ours is using a banned email address.
// If they are, redirect them to change it
if($mybb->user['uid'] && is_banned_email($mybb->user['email']) && $mybb->settings['emailkeep'] != 1)
{
	if(
		!(THIS_SCRIPT == 'usercp.php' && in_array($mybb->get_input('action'), array('email', 'do_email'))) &&
		!(THIS_SCRIPT == 'member.php' && $mybb->get_input('action') == 'activate')
	)
	{
		redirect('usercp.php?action=email');
	}
	else if($mybb->request_method != 'post')
	{
		$banned_email_error = inline_error(array($lang->banned_email_warning));
	}
}

// work out which items the user has collapsed
$collapse = $collapsed = $collapsedimg = $collapsedthead = array();

if(!empty($mybb->cookies['collapsed']))
{
	$colcookie = $mybb->cookies['collapsed'];

	// Preserve and don't unset $collapse, will be needed globally throughout many pages
	$collapse = explode("|", $colcookie);
	foreach($collapse as $val)
	{
		$collapsed[$val."_e"] = "display: none;";
		$collapsedimg[$val] = "_collapsed";
		$collapsedthead[$val] = " thead_collapsed";
	}
}

// Run hooks for end of global.php
$plugins->run_hooks('global_end');

$globaltime = $maintimer->getTime();
