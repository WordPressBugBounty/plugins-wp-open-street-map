<?php

/*

Plugin Name: WP Open Street Map
Plugin URI: 
Version: 1.51
Description: Create map with marker on Open Street Map 
Author: InfoD74
Author URI: https://www.info-d-74.com/en/shop/
Network: false
Text Domain: wp-open-street-map
Domain Path: /languages

*/

define('WP_OSM_OPENLAYERS_DIR', 'js/OpenLayers/v10.11.0/');
define('WP_OSM_DEFAULT_MAP_NAME', 'WP OSM');
define('WP_OSM_DEFAULT_MAP_WIDTH', '100%');
define('WP_OSM_DEFAULT_MAP_HEIGHT', '500px');
define('WP_OSM_DEFAULT_MAP_ZOOM', 2);

//litespeed exclue ol.js minifiing (cause error)
if ( is_plugin_active('litespeed-cache/litespeed-cache.php') ) {

	add_filter( 'litespeed_optimize_js_excludes', function ( $e ) {
	    $e[] = 'ol.js';
	    return $e;
	});

}

register_activation_hook( __FILE__, 'wp_openstreetmap_install' );

register_uninstall_hook(__FILE__, 'wp_openstreetmap_desinstall');


function wp_openstreetmap_install($network_wide) {

	global $wpdb;

	if (is_multisite() && $network_wide) {

		// get ids of all sites

		$blogids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs");

		foreach ($blogids as $blog_id) {

			switch_to_blog($blog_id);

			// create tables for each site
			wp_openstreetmap_create_tables();

			restore_current_blog();

		}

	}
	else
		wp_openstreetmap_create_tables();

}

function wp_openstreetmap_create_tables() {

	global $wpdb;

	$maps_table = $wpdb->prefix . "wp_openstreetmap";

	$maps_markers_table = $wpdb->prefix . "wp_openstreetmap_markers";


	require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

	$sql = "

        CREATE TABLE `".$maps_table."` (

          id int(11) NOT NULL AUTO_INCREMENT,          

          name varchar(50) NOT NULL,

          width varchar(10) NOT NULL,

          height varchar(10) NOT NULL,

          zoom int(3) NOT NULL,

          latitude float(11) NOT NULL,

          longitude float(11) NOT NULL,

          PRIMARY KEY  (id)

        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;

    ";

    dbDelta($sql);

    $sql = "

        CREATE TABLE `".$maps_markers_table."` (

          id int(11) NOT NULL AUTO_INCREMENT,          

          name varchar(50) NOT NULL,

          description varchar(255) NOT NULL,

          icon varchar(500) NOT NULL,

          latitude float(10) NOT NULL,

          longitude float(10) NOT NULL,

          id_map int(11),

          PRIMARY KEY (id)

        ) ENGINE=InnoDB DEFAULT CHARSET=utf8 AUTO_INCREMENT=1 ;

    ";   

    dbDelta($sql);

}

function wp_openstreetmap_desinstall() {

	if (is_multisite())	{

		global $wpdb;

		// get ids of all sites

		$blogids = $wpdb->get_col("SELECT blog_id FROM $wpdb->blogs");

		foreach ($blogids as $blog_id) {

			switch_to_blog($blog_id);

			// create tables for each site

			wp_openstreetmap_drop_tables();

			restore_current_blog();

		}

	}
	else

		wp_openstreetmap_drop_tables();	
}

function wp_openstreetmap_drop_tables() {

	global $wpdb;

	$maps_table = $wpdb->prefix . "wp_openstreetmap";

	$maps_markers_table = $wpdb->prefix . "wp_openstreetmap_markers";

	//suppression des tables

	$sql = "DROP TABLE ".$maps_table.";";

	$wpdb->query($sql);


    $sql = "DROP TABLE ".$maps_markers_table.";";   

	$wpdb->query($sql);

}


add_action( 'admin_menu', 'register_wp_openstreetmap_menu' );



function register_wp_openstreetmap_menu() {

	add_menu_page('WP OpenStreetMap', 'WP OpenStreetMap', 'edit_pages', 'wp_openstreetmaps', 'wp_openstreetmaps', plugins_url( 'images/icon.png', __FILE__ ), 38);

}



add_action('admin_print_styles', 'wp_openstreetmap_css' );



function wp_openstreetmap_css() {

    wp_enqueue_style( 'WPOpenStreetMapStylesheet', plugins_url('css/admin.css', __FILE__) );

}



add_action( 'admin_enqueue_scripts', 'load_script_wp_openstreetmap' );

function load_script_wp_openstreetmap() {

	wp_enqueue_media();

}



function wp_openstreetmaps() {



	global $wpdb;



	$maps_table = $wpdb->prefix . "wp_openstreetmap";

	$maps_markers_table = $wpdb->prefix . "wp_openstreetmap_markers";



	if(current_user_can('edit_pages'))

	{

		if(isset($_GET['task']))
		{

			switch($_GET['task'])
			{


				case 'new':

					if(wp_verify_nonce($_REQUEST['_wpnonce'], 'edit_wposm'))
					{
						$query = "INSERT INTO ".$maps_table." (`name`, `width`, `height`, `zoom`, `latitude`, `longitude`)
						VALUES (%s, %s, %s, %d, 0, 0)";

						$query = $wpdb->prepare( $query, sanitize_text_field(WP_OSM_DEFAULT_MAP_NAME), sanitize_text_field(WP_OSM_DEFAULT_MAP_WIDTH), sanitize_text_field(WP_OSM_DEFAULT_MAP_HEIGHT), intval(WP_OSM_DEFAULT_MAP_ZOOM));

						$wpdb->query( $query );

						//on affiche toutes les maps

						$maps = $wpdb->get_results("SELECT * FROM ".$maps_table." ORDER BY name");

						include(plugin_dir_path( __FILE__ ) . 'views/maps.php');

					}

				break;


				case 'edit':



					if(wp_verify_nonce($_REQUEST['_wpnonce'], 'edit_wposm'))

					{

						if(sizeof($_POST))

						{



							$query = "REPLACE INTO ".$maps_table." (`id`, `name`, `width`, `height`, `zoom`, `latitude`, `longitude`)

							VALUES (%d, %s, %s, %s, %d, %f, %f)";



							$query = $wpdb->prepare( $query, $_POST['id'], stripslashes_deep(sanitize_text_field($_POST['name'])), sanitize_text_field($_POST['width']), sanitize_text_field($_POST['height']), intval($_POST['zoom']), intval($_POST['latitude']), intval($_POST['longitude']) );



							$wpdb->query( $query );



							if(is_numeric($_POST['id']))

								$id = $_POST['id'];

							else

								$id = $wpdb->insert_id;



							//on affiche toutes les maps

							$maps = $wpdb->get_results("SELECT * FROM ".$maps_table." ORDER BY name");

							include(plugin_dir_path( __FILE__ ) . 'views/maps.php');



						}

						else

						{

							//édition d'une map existante ?

							if(is_numeric($_GET['id']))

							{

								$q = "SELECT * FROM ".$maps_table." WHERE id = %d";

								$query = $wpdb->prepare( $q, $_GET['id']);

								$map = $wpdb->get_row( $query );

							}



							if(empty($map))

								$map = (object)'';



							include(plugin_dir_path( __FILE__ ) . 'views/edit.php');



						}

					}

					else

						echo '<p class="notice notice-error">Error nonce incorrect! <a href="'.esc_url(admin_url('admin.php?page=wp_openstreetmaps')).'">Go back to maps list</a></p>';



				break;



				case 'manage':



					if(is_numeric($_GET['id']) && wp_verify_nonce($_REQUEST['_wpnonce'], 'edit_wposm'))

					{

						$q = "SELECT * FROM ".$maps_table." WHERE id = %d";

						$query = $wpdb->prepare( $q, $_GET['id']);

						$map = $wpdb->get_row( $query );



						if($map)

						{

							//update markers ?

							if(sizeof($_POST) > 0)

							{

								$q = "DELETE FROM ".$maps_markers_table." WHERE id_map = %d";

								$query = $wpdb->prepare( $q, $_GET['id']);

								$wpdb->query( $query );



								foreach($_POST['icon_url'] as $i => $icon_url)

								{

									$q = "REPLACE INTO ".$maps_markers_table." VALUES ('', %s, %s, %s, %f, %f, %d)";

									$coords = explode(',', $_POST['icon_coords'][$i]);

									$query = $wpdb->prepare( $q, stripslashes_deep(sanitize_text_field($_POST['icon_name'][$i])), stripslashes_deep(wp_kses_post(html_entity_decode($_POST['icon_description'][$i]))), sanitize_text_field($_POST['icon_url'][$i]), floatval($coords[1]), floatval($coords[0]), intval($_GET['id']));

									$wpdb->query( $query );

								}



							}



							$q = "SELECT * FROM ".$maps_markers_table." WHERE id_map = %d";

							$query = $wpdb->prepare( $q, intval($_GET['id']));

							$markers = $wpdb->get_results( $query );



							if(is_numeric($_GET['id_marker']))

							{

								foreach ($icons as $icon) {

									if($icon->id == $_GET['id_marker'])

										break;

								}

							}



							include(plugin_dir_path( __FILE__ ) . 'views/manage.php');



						}

					}

					else

						echo '<p class="notice notice-error">Missing ID or nonce incorrect! <a href="'.esc_url(admin_url('admin.php?page=wp_openstreetmaps')).'">Go back to maps list</a></p>';



				break;



				case 'remove':



					if(is_numeric($_GET['id']) && wp_verify_nonce($_REQUEST['_wpnonce'], 'remove_wposm'))

					{

						//on supprime les markers et la carte

						$q = "DELETE FROM ".$maps_markers_table." WHERE id_map = %d";

						$query = $wpdb->prepare( $q, intval($_GET['id']));

						$wpdb->query( $query );



						$q = "DELETE FROM ".$maps_table." WHERE id = %d";

						$query = $wpdb->prepare( $q, intval($_GET['id']));

						$wpdb->query( $query );

					}



					//on affiche tous les graphs

					$maps = $wpdb->get_results("SELECT * FROM ".$maps_table." ORDER BY name");

					include(plugin_dir_path( __FILE__ ) . 'views/maps.php');



				break;



			}



		}

		else

		{



			if(!is_numeric($_GET['id']))

			{

				//on affiche toutes les cartes

				$maps = $wpdb->get_results("SELECT * FROM ".$maps_table." ORDER BY name");

				include(plugin_dir_path( __FILE__ ) . 'views/maps.php');



			}



		}



	}



}





add_shortcode('wp-osm', 'display_wp_openstreetmap');



function display_wp_openstreetmap($atts) {



	if(is_numeric($atts['id']))

	{

		global $wpdb;



		$maps_table = $wpdb->prefix . "wp_openstreetmap";

		$maps_markers_table = $wpdb->prefix . "wp_openstreetmap_markers";

		$q = "SELECT * FROM ".$maps_table." WHERE id = %d";

		$id_map = intval($atts['id']);

		$query = $wpdb->prepare( $q, $id_map);

		$map = $wpdb->get_row( $query );



		if($map)

		{

			$q = "SELECT * FROM ".$maps_table." WHERE id = %d";

			$query = $wpdb->prepare( $q, $id_map );

			$map = $wpdb->get_row( $query );

			$q = "SELECT * FROM ".$maps_markers_table." WHERE id_map = %d";

			$query = $wpdb->prepare( $q, $id_map );

			$map->markers = $wpdb->get_results( $query );



			//on inclut jquery

			wp_enqueue_script( 'jquery' );

			//wp_enqueue_script( 'wp-openstreetmap-api',  'https://cdn.jsdelivr.net/npm/ol@v10.11.0/dist/ol.js') ;
			wp_enqueue_script( 'wp-openstreetmap-api',  plugins_url(WP_OSM_OPENLAYERS_DIR.'dist/ol.js', __FILE__)) ;

			wp_enqueue_script_module( 'wp-openstreetmap-js', plugins_url( 'js/front.js', __FILE__ ));

			wp_enqueue_style( 'wp-openstreetmapFrontStylesheet', plugins_url('css/front.css', __FILE__) );

			//wp_enqueue_style( 'wp-openstreetmapPro-OL-CSS', 'https://cdn.jsdelivr.net/npm/ol@v10.11.0/ol.css');
			wp_enqueue_style( 'wp-openstreetmapPro-OL-CSS', plugins_url(WP_OSM_OPENLAYERS_DIR.'ol.css', __FILE__));



			$html = '';



			ob_start();

			include(plugin_dir_path( __FILE__ ) . 'views/map.tpl.php');

			$html .= ob_get_clean();



			return $html;

		}	

		else

			return 'Map ID '.$id_map.' not found !';	



	}



}



function wp_openstreetmap_textdomain() {

    load_plugin_textdomain( 'wp-open-street-map', FALSE, basename( dirname( __FILE__ ) ) . '/languages/' );

}

add_action( 'plugins_loaded', 'wp_openstreetmap_textdomain' );



?>