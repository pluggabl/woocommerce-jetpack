<?php
/**
 * Booster for WooCommerce - Shortcodes - Products Add Form
 *
 * @version 7.2.6
 * @since   2.5.0
 * @author  Pluggabl LLC.
 * @package Booster_For_WooCommerce/shortcodes
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'WCJ_Products_Add_Form_Shortcodes' ) ) :
	/**
	 * WCJ_Products_Add_Form_Shortcodes.
	 */
	class WCJ_Products_Add_Form_Shortcodes extends WCJ_Shortcodes {


		/**
		 * Constructor.
		 *
		 * @version 2.8.0
		 * @since   2.5.0
		 * @todo    refill image on not validated (or after successful addition); more messages options; more styling options; custom fields;
		 * @todo    (maybe) `product_id => ( isset( $_GET['wcj_edit_product'] ) ? $_GET['wcj_edit_product'] : 0 )`
		 */
		public function __construct() {

			$this->the_shortcodes = array(
				'wcj_product_add_new',
			);

			$this->the_atts = array(
				'product_id'             => 0,
				'post_status'            => wcj_get_option( 'wcj_product_by_user_status', 'draft' ),

				'desc_enabled'           => wcj_get_option( 'wcj_product_by_user_desc_enabled', 'no' ),
				'short_desc_enabled'     => wcj_get_option( 'wcj_product_by_user_short_desc_enabled', 'no' ),
				'regular_price_enabled'  => wcj_get_option( 'wcj_product_by_user_regular_price_enabled', 'no' ),
				'sale_price_enabled'     => wcj_get_option( 'wcj_product_by_user_sale_price_enabled', 'no' ),
				'external_url_enabled'   => wcj_get_option( 'wcj_product_by_user_external_url_enabled', 'no' ),
				'cats_enabled'           => wcj_get_option( 'wcj_product_by_user_cats_enabled', 'no' ),
				'tags_enabled'           => wcj_get_option( 'wcj_product_by_user_tags_enabled', 'no' ),
				'image_enabled'          => apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_product_by_user_image_enabled', 'no' ) ),

				'desc_required'          => wcj_get_option( 'wcj_product_by_user_desc_required', 'no' ),
				'short_desc_required'    => wcj_get_option( 'wcj_product_by_user_short_desc_required', 'no' ),
				'regular_price_required' => wcj_get_option( 'wcj_product_by_user_regular_price_required', 'no' ),
				'sale_price_required'    => wcj_get_option( 'wcj_product_by_user_sale_price_required', 'no' ),
				'external_url_required'  => wcj_get_option( 'wcj_product_by_user_external_url_required', 'no' ),
				'cats_required'          => wcj_get_option( 'wcj_product_by_user_cats_required', 'no' ),
				'tags_required'          => wcj_get_option( 'wcj_product_by_user_tags_required', 'no' ),
				'image_required'         => apply_filters( 'booster_option', 'no', wcj_get_option( 'wcj_product_by_user_image_required', 'no' ) ),

				'visibility'             => implode( ',', wcj_get_option( 'wcj_product_by_user_user_visibility', array() ) ),
				'module'                 => 'product_by_user',
				'module_name'            => 'Product by User',
			);

			wcj_init_presentation(
				function () {
					if ( isset( $this->the_atts['module_name'] ) && 'Product by User' === $this->the_atts['module_name'] ) {
						$this->the_atts['module_name'] = __( 'Product by User', 'woocommerce-jetpack' );
					}
				}
			);

			if ( 'external' !== wcj_get_option( 'wcj_product_by_user_product_type', 'simple' ) ) {
				$this->the_atts['external_url_enabled']  = 'no';
				$this->the_atts['external_url_required'] = 'no';
			}

			$this->the_atts['custom_taxonomies_total'] = apply_filters( 'booster_option', 1, wcj_get_option( 'wcj_product_by_user_custom_taxonomies_total', 1 ) );
			for ( $i = 1; $i <= $this->the_atts['custom_taxonomies_total']; $i++ ) {
				$this->the_atts[ 'custom_taxonomy_' . $i . '_enabled' ]  = wcj_get_option( 'wcj_product_by_user_custom_taxonomy_' . $i . '_enabled', 'no' );
				$this->the_atts[ 'custom_taxonomy_' . $i . '_required' ] = wcj_get_option( 'wcj_product_by_user_custom_taxonomy_' . $i . '_required', 'no' );
				$this->the_atts[ 'custom_taxonomy_' . $i . '_id' ]       = wcj_get_option( 'wcj_product_by_user_custom_taxonomy_' . $i . '_id', '' );
				$this->the_atts[ 'custom_taxonomy_' . $i . '_title' ]    = wcj_get_option( 'wcj_product_by_user_custom_taxonomy_' . $i . '_title', '' );
			}

			parent::__construct();
		}

		/**
		 * Init_atts.
		 *
		 * @version 7.2.1
		 * @param array $atts The user defined shortcode attributes.
		 */
		public function init_atts( $atts ) {
			$atts['product_id']              = (int) wcj_sanitize_input_attribute_values( $atts['product_id'] );
			$atts['post_status']             = wcj_sanitize_input_attribute_values( $atts['post_status'] );
			$atts['desc_enabled']            = wcj_sanitize_input_attribute_values( $atts['desc_enabled'] );
			$atts['short_desc_enabled']      = wcj_sanitize_input_attribute_values( $atts['short_desc_enabled'] );
			$atts['regular_price_enabled']   = wcj_sanitize_input_attribute_values( $atts['regular_price_enabled'] );
			$atts['sale_price_enabled']      = wcj_sanitize_input_attribute_values( $atts['sale_price_enabled'] );
			$atts['external_url_enabled']    = wcj_sanitize_input_attribute_values( $atts['external_url_enabled'] );
			$atts['cats_enabled']            = wcj_sanitize_input_attribute_values( $atts['cats_enabled'] );
			$atts['tags_enabled']            = wcj_sanitize_input_attribute_values( $atts['tags_enabled'] );
			$atts['image_gallery_enabled']   = wcj_sanitize_input_attribute_values( $atts['image_gallery_enabled'] );
			$atts['image_enabled']           = wcj_sanitize_input_attribute_values( $atts['image_enabled'] );
			$atts['desc_required']           = wcj_sanitize_input_attribute_values( $atts['desc_required'] );
			$atts['short_desc_required']     = wcj_sanitize_input_attribute_values( $atts['short_desc_required'] );
			$atts['regular_price_required']  = wcj_sanitize_input_attribute_values( $atts['regular_price_required'] );
			$atts['sale_price_required']     = wcj_sanitize_input_attribute_values( $atts['sale_price_required'] );
			$atts['external_url_required']   = wcj_sanitize_input_attribute_values( $atts['external_url_required'] );
			$atts['cats_required']           = wcj_sanitize_input_attribute_values( $atts['cats_required'] );
			$atts['tags_required']           = wcj_sanitize_input_attribute_values( $atts['tags_required'] );
			$atts['image_required']          = wcj_sanitize_input_attribute_values( $atts['image_required'] );
			$atts['image_gallery_required']  = wcj_sanitize_input_attribute_values( $atts['image_gallery_required'] );
			$atts['visibility']              = wcj_sanitize_input_attribute_values( $atts['visibility'], 'restrict_quotes' );
			$atts['module']                  = wcj_sanitize_input_attribute_values( $atts['module'] );
			$atts['module_name']             = wcj_sanitize_input_attribute_values( $atts['module_name'] );
			$atts['custom_taxonomies_total'] = wcj_sanitize_input_attribute_values( $atts['custom_taxonomies_total'] );
			for ( $i = 1; $i <= $atts['custom_taxonomies_total']; $i++ ) {
				$atts[ 'custom_taxonomy_' . $i . '_enabled' ]  = wcj_sanitize_input_attribute_values( $atts[ 'custom_taxonomy_' . $i . '_enabled' ] );
				$atts[ 'custom_taxonomy_' . $i . '_required' ] = wcj_sanitize_input_attribute_values( $atts[ 'custom_taxonomy_' . $i . '_required' ] );
				$atts[ 'custom_taxonomy_' . $i . '_id' ]       = wcj_sanitize_input_attribute_values( $atts[ 'custom_taxonomy_' . $i . '_id' ] );
				$atts[ 'custom_taxonomy_' . $i . '_title' ]    = wcj_sanitize_input_attribute_values( $atts[ 'custom_taxonomy_' . $i . '_title' ] );
			}
			return $atts;
		}


		/**
		 * Returns the image MIME types accepted by the Product by User upload form.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @return array
		 */
		protected function get_product_by_user_image_mimes() {
			return apply_filters(
				'wcj_product_by_user_allowed_image_mime_types',
				array(
					'jpg|jpeg|jpe' => 'image/jpeg',
					'gif'          => 'image/gif',
					'png'          => 'image/png',
					'webp'         => 'image/webp',
					'heic'         => 'image/heic',
					'heif'         => 'image/heif',
				)
			);
		}

		/**
		 * Converts PHP upload error codes into safe messages.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param int $error_code defines the upload error code.
		 * @return string
		 */
		protected function get_product_by_user_upload_error_message( $error_code ) {
			switch ( (int) $error_code ) {
				case UPLOAD_ERR_INI_SIZE:
				case UPLOAD_ERR_FORM_SIZE:
					return __( 'The uploaded image is too large.', 'woocommerce-jetpack' );
				case UPLOAD_ERR_PARTIAL:
					return __( 'The image was only partially uploaded. Please try again.', 'woocommerce-jetpack' );
				case UPLOAD_ERR_NO_TMP_DIR:
				case UPLOAD_ERR_CANT_WRITE:
				case UPLOAD_ERR_EXTENSION:
					return __( 'The image could not be uploaded. Please try again or contact the store owner.', 'woocommerce-jetpack' );
				default:
					return __( 'The uploaded image is not valid.', 'woocommerce-jetpack' );
			}
		}

		/**
		 * Normalizes single and multiple file upload arrays.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param array $uploaded defines the raw upload array.
		 * @return array
		 */
		protected function normalize_product_by_user_uploads( $uploaded ) {
			if ( ! is_array( $uploaded ) || ! isset( $uploaded['name'] ) ) {
				return array();
			}

			if ( ! is_array( $uploaded['name'] ) ) {
				return array( $uploaded );
			}

			$files = array();
			foreach ( $uploaded['name'] as $index => $name ) {
				$files[] = array(
					'name'     => $name,
					'type'     => isset( $uploaded['type'][ $index ] ) ? $uploaded['type'][ $index ] : '',
					'tmp_name' => isset( $uploaded['tmp_name'][ $index ] ) ? $uploaded['tmp_name'][ $index ] : '',
					'error'    => isset( $uploaded['error'][ $index ] ) ? $uploaded['error'][ $index ] : UPLOAD_ERR_NO_FILE,
					'size'     => isset( $uploaded['size'][ $index ] ) ? $uploaded['size'][ $index ] : 0,
				);
			}

			return $files;
		}

		/**
		 * Checks whether a Product by User file field contains a real upload attempt.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $field_name defines the file input name.
		 * @return bool
		 */
		protected function has_product_by_user_uploaded_file( $field_name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			if ( empty( $_FILES ) || ! isset( $_FILES[ $field_name ] ) || ! is_array( $_FILES[ $field_name ] ) ) {
				return false;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File arrays are only inspected for upload presence here.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			$files = $this->normalize_product_by_user_uploads( $_FILES[ $field_name ] );
			foreach ( $files as $file ) {
				$error_code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
				$file_name  = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';

				if ( UPLOAD_ERR_NO_FILE !== $error_code || '' !== $file_name ) {
					return true;
				}
			}

			return false;
		}

		/**
		 * Validates a Product by User image upload before it can be moved to uploads.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param array $file defines the uploaded file array.
		 * @return array|WP_Error
		 */
		protected function validate_product_by_user_image_upload( $file ) {
			if ( ! is_array( $file ) || ! isset( $file['error'], $file['name'], $file['tmp_name'], $file['size'] ) ) {
				return new WP_Error( 'wcj_product_by_user_image_invalid', __( 'The uploaded image is not valid.', 'woocommerce-jetpack' ) );
			}

			$error_code = (int) $file['error'];
			if ( UPLOAD_ERR_OK !== $error_code ) {
				return new WP_Error( 'wcj_product_by_user_image_upload_error', $this->get_product_by_user_upload_error_message( $error_code ) );
			}

			$file_name = sanitize_file_name( wp_unslash( $file['name'] ) );
			$tmp_name  = is_string( $file['tmp_name'] ) ? $file['tmp_name'] : '';
			$file_size = (int) $file['size'];

			if ( '' === $file_name || '' === $tmp_name || $file_size <= 0 ) {
				return new WP_Error( 'wcj_product_by_user_image_empty', __( 'The uploaded image is empty or invalid.', 'woocommerce-jetpack' ) );
			}

			if ( ! is_uploaded_file( $tmp_name ) ) {
				return new WP_Error( 'wcj_product_by_user_image_not_uploaded', __( 'The uploaded image could not be verified.', 'woocommerce-jetpack' ) );
			}

			$file_type = wp_check_filetype_and_ext( $tmp_name, $file_name, $this->get_product_by_user_image_mimes() );
			if ( empty( $file_type['ext'] ) || empty( $file_type['type'] ) || 0 !== strpos( $file_type['type'], 'image/' ) ) {
				return new WP_Error( 'wcj_product_by_user_image_type_blocked', __( 'File type is not allowed. Please upload a JPG, PNG, GIF, WEBP, HEIC, or HEIF image.', 'woocommerce-jetpack' ) );
			}

			if ( ! empty( $file_type['proper_filename'] ) ) {
				$file_name = sanitize_file_name( $file_type['proper_filename'] );
			}

			return array(
				'name'     => $file_name,
				'type'     => sanitize_mime_type( $file_type['type'] ),
				'tmp_name' => $tmp_name,
				'error'    => UPLOAD_ERR_OK,
				'size'     => $file_size,
			);
		}

		/**
		 * Gets validated image uploads for the Product by User form.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $field_name defines the file input name.
		 * @return array
		 */
		protected function get_validated_product_by_user_image_uploads( $field_name ) {
			$results = array(
				'files'  => array(),
				'errors' => array(),
			);

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			if ( empty( $_FILES ) || ! isset( $_FILES[ $field_name ] ) || ! is_array( $_FILES[ $field_name ] ) ) {
				return $results;
			}

			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File arrays are normalized and validated below.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			$files = $this->normalize_product_by_user_uploads( $_FILES[ $field_name ] );
			foreach ( $files as $file ) {
				$error_code = isset( $file['error'] ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
				$file_name  = isset( $file['name'] ) ? sanitize_file_name( wp_unslash( $file['name'] ) ) : '';

				if ( UPLOAD_ERR_NO_FILE === $error_code || '' === $file_name ) {
					continue;
				}

				$validated_file = $this->validate_product_by_user_image_upload( $file );
				if ( is_wp_error( $validated_file ) ) {
					$results['errors'][] = $validated_file->get_error_message();
					continue;
				}

				$results['files'][] = $validated_file;
			}

			return $results;
		}

		/**
		 * Attaches a validated Product by User image upload to a product.
		 *
		 * @version 8.0.2
		 * @since   8.0.2
		 * @param string $field_name defines the file input name.
		 * @param array  $file defines the validated uploaded file.
		 * @param int    $product_id defines the product ID.
		 * @return int|WP_Error
		 */
		protected function attach_product_by_user_image_upload( $field_name, $file, $product_id ) {
			if ( ! is_array( $file ) || empty( $file['tmp_name'] ) ) {
				return new WP_Error( 'wcj_product_by_user_image_missing', __( 'The uploaded image is not valid.', 'woocommerce-jetpack' ) );
			}

			$validated_file = $this->validate_product_by_user_image_upload( $file );
			if ( is_wp_error( $validated_file ) ) {
				return $validated_file;
			}

			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';

			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			$had_original_file = isset( $_FILES[ $field_name ] );
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Helper is reached from the nonce-verified product form; uploaded files are normalized and checked for provenance, size and MIME before attachment.
			$original_file         = $had_original_file ? $_FILES[ $field_name ] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- Preserve the native upload entry after the nonce-verified form and file validation.
			$_FILES[ $field_name ] = $validated_file;

			$attachment_id = media_handle_upload(
				$field_name,
				$product_id,
				array(),
				array(
					'test_form' => false,
					'mimes'     => $this->get_product_by_user_image_mimes(),
				)
			);

			if ( $had_original_file ) {
				$_FILES[ $field_name ] = $original_file;
			} else {
				unset( $_FILES[ $field_name ] );
			}

			return $attachment_id;
		}

		/**
		 * Keep frontend product text literal, including inactive shortcode names.
		 *
		 * @param mixed $value Unslashed frontend text.
		 * @return string
		 */
		private function sanitize_product_by_user_text( $value ) {
			if ( ! is_string( $value ) ) {
				return '';
			}
			$value = sanitize_text_field( $value );
			for ( $i = 0; $i < 5; $i++ ) {
				$stripped = strip_shortcodes( $value );
				if ( $stripped === $value ) {
					break;
				}
				$value = $stripped;
			}
			if ( strip_shortcodes( $value ) !== $value ) {
				$value = str_replace( array( '[', ']' ), '', $value );
			}
			return strtr( $value, array( '[' => '&#091;', ']' => '&#093;' ) );
		}

		/**
		 * Check whether an attachment is exclusively owned by this product and user.
		 *
		 * Shared media library items must only be detached, never permanently deleted.
		 *
		 * @since 10.2.0
		 * @param int $attachment_id Attachment post ID.
		 * @param int $product_id    Product post ID.
		 * @param int $user_id       Current user ID.
		 * @return bool
		 */
		protected function can_permanently_delete_product_attachment( $attachment_id, $product_id, $user_id ) {
			global $wpdb;

			$attachment_id = absint( $attachment_id );
			$product_id    = absint( $product_id );
			$user_id       = absint( $user_id );

			if ( $attachment_id <= 0 || $product_id <= 0 || $user_id <= 0 ) {
				return false;
			}
			if ( 'attachment' !== get_post_type( $attachment_id ) ) {
				return false;
			}
			if ( (int) get_post_field( 'post_parent', $attachment_id ) !== $product_id ) {
				return false;
			}
			if ( (int) get_post_field( 'post_author', $attachment_id ) !== $user_id ) {
				return false;
			}

			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$other_thumb_ref = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(1) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s AND post_id != %d",
					(string) $attachment_id,
					$product_id
				)
			);
			if ( $other_thumb_ref > 0 ) {
				return false;
			}

			$gallery_rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND meta_value LIKE %s",
					'%' . $wpdb->esc_like( (string) $attachment_id ) . '%'
				)
			);
			// phpcs:enable
			if ( is_array( $gallery_rows ) ) {
				foreach ( $gallery_rows as $row ) {
					$ids = array_map( 'absint', array_filter( explode( ',', (string) $row->meta_value ) ) );
					if ( in_array( $attachment_id, $ids, true ) ) {
						return false;
					}
				}
			}

			return true;
		}

		/**
		 * Restore only our literal bracket entities before contextual form escaping.
		 *
		 * @param string $value Saved or submitted product text.
		 * @return string
		 */
		private function product_by_user_text_for_form( $value ) {
			return strtr( $value, array( '&#091;' => '[', '&#093;' => ']' ) );
		}

		/**
		 * Wc_add_new_product.
		 *
		 * @version 2.8.0
		 * @since   2.5.0
		 * @todo    image gallery: `<input type="file" multiple>` or separate `<input type="file">` for each file; `update_post_meta( $product_id, '_product_image_gallery', implode( ',', $attach_ids ) );`
		 * @param array $args The user defined shortcode args.
		 * @param array $shortcode_atts The user defined shortcode shortcode_atts.
		 */
		public function wc_add_new_product( $args, $shortcode_atts ) {

			$product_post = array(
				'post_title'   => $args['title'],
				'post_content' => $args['desc'],
				'post_excerpt' => $args['short_desc'],
				'post_type'    => 'product',
				'post_status'  => 'draft',
			);

			if ( 0 === $shortcode_atts['product_id'] ) {
				$product_id = wp_insert_post( $product_post );
			} else {
				$product_id = $shortcode_atts['product_id'];
				wp_update_post( array_merge( array( 'ID' => $product_id ), $product_post ) );
			}

			// Insert the post into the database.
			if ( 0 !== $product_id ) {

				wp_set_object_terms( $product_id, wcj_get_option( 'wcj_product_by_user_product_type', 'simple' ), 'product_type' );
				wp_set_object_terms( $product_id, $args['cats'], 'product_cat' );
				wp_set_object_terms( $product_id, $args['tags'], 'product_tag' );

				for ( $i = 1; $i <= $this->the_atts['custom_taxonomies_total']; $i++ ) {
					if ( 'yes' === $this->the_atts[ 'custom_taxonomy_' . $i . '_enabled' ] && '' !== $this->the_atts[ 'custom_taxonomy_' . $i . '_id' ] ) {
						wp_set_object_terms( $product_id, $args[ 'custom_taxonomy_' . $i ], $this->the_atts[ 'custom_taxonomy_' . $i . '_id' ] );
					}
				}

				update_post_meta( $product_id, '_regular_price', $args['regular_price'] );
				update_post_meta( $product_id, '_sale_price', $args['sale_price'] );
				if ( '' === $args['sale_price'] ) {
					update_post_meta( $product_id, '_price', $args['regular_price'] );
				} else {
					update_post_meta( $product_id, '_price', $args['sale_price'] );
				}
				update_post_meta( $product_id, '_visibility', 'visible' );
				update_post_meta( $product_id, '_stock_status', 'instock' );

				if ( 'external' === wcj_get_option( 'wcj_product_by_user_product_type', 'simple' ) ) {
					update_post_meta( $product_id, '_product_url', $args['external_url'] );
				}

				// Image.
				if ( ! empty( $args['image'] ) && is_array( $args['image'] ) && ! empty( $args['image']['tmp_name'] ) ) {
					$attach_id = $this->attach_product_by_user_image_upload( 'wcj_add_new_product_image', $args['image'], $product_id );
					if ( ! is_wp_error( $attach_id ) && $attach_id ) {
						set_post_thumbnail( $product_id, $attach_id );
					}
				}

				wp_update_post(
					array(
						'ID'          => $product_id,
						'post_status' => $shortcode_atts['post_status'],
					)
				);
			}

			return $product_id;
		}

		/**
		 * Validate_args.
		 *
		 * @version 7.1.8
		 * @since   2.5.0
		 * @param array $args The user defined shortcode args.
		 * @param array $shortcode_atts The user defined shortcode shortcode_atts.
		 */
		public function validate_args( $args, $shortcode_atts ) {
			$errors = '';
			if ( '' === $args['title'] ) {
				$errors .= '<li>' . __( 'Title is required!', 'woocommerce-jetpack' ) . '</li>';
			}

			foreach ( array( 'image_upload_errors', 'image_gallery_upload_errors' ) as $upload_error_key ) {
				if ( ! empty( $args[ $upload_error_key ] ) && is_array( $args[ $upload_error_key ] ) ) {
					foreach ( $args[ $upload_error_key ] as $upload_error ) {
						$errors .= '<li>' . esc_html( $upload_error ) . '</li>';
					}
				}
			}

			if ( 'yes' === wcj_get_option( 'wcj_product_by_user_require_unique_title', 'no' ) && 0 === $shortcode_atts['product_id'] ) {
				if ( ! function_exists( 'post_exists' ) ) {
					require_once ABSPATH . 'wp-admin/includes/post.php';
				}
				if ( post_exists( $args['title'] ) ) {
					$errors .= '<li>' . __( 'Product exists!', 'woocommerce-jetpack' ) . '</li>';
				}
			}

			$fields = array(
				'desc'          => __( 'Description', 'woocommerce-jetpack' ),
				'short_desc'    => __( 'Short Description', 'woocommerce-jetpack' ),
				'image'         => __( 'Image', 'woocommerce-jetpack' ),
				'regular_price' => __( 'Regular Price', 'woocommerce-jetpack' ),
				'sale_price'    => __( 'Sale Price', 'woocommerce-jetpack' ),
				'external_url'  => __( 'Product URL', 'woocommerce-jetpack' ),
				'cats'          => __( 'Categories', 'woocommerce-jetpack' ),
				'tags'          => __( 'Tags', 'woocommerce-jetpack' ),
			);
			for ( $i = 1; $i <= $this->the_atts['custom_taxonomies_total']; $i++ ) {
				$fields[ 'custom_taxonomy_' . $i ] = $this->the_atts[ 'custom_taxonomy_' . $i . '_title' ];
			}
			foreach ( $fields as $field_id => $field_desc ) {
				if ( 'yes' === $shortcode_atts[ $field_id . '_enabled' ] && 'yes' === $shortcode_atts[ $field_id . '_required' ] ) {
					$is_missing = false;
					if ( 'image' === $field_id && empty( $args['image_upload_errors'] ) && ( '' === $args[ $field_id ] || ! isset( $args[ $field_id ]['tmp_name'] ) || '' === $args[ $field_id ]['tmp_name'] ) ) {
						$is_missing = true;
					} elseif ( empty( $args[ $field_id ] ) ) {
						$is_missing = true;
					}
					if ( $is_missing ) {
						/* translators: %s: translation added */
						$errors .= '<li>' . sprintf( __( '%s is required!', 'woocommerce-jetpack' ), $field_desc ) . '</li>';
					}
				}
			}

			if ( $args['sale_price'] > $args['regular_price'] ) {
				$errors .= '<li>' . __( 'Sale price must be less than the regular price!', 'woocommerce-jetpack' ) . '</li>';
			}

			// Verify actual Product by User image uploads before they can be moved to public uploads.
			if ( ! empty( $args['image'] ) && is_array( $args['image'] ) ) {
				$product_image = $this->validate_product_by_user_image_upload( $args['image'] );
				if ( is_wp_error( $product_image ) ) {
					$errors .= '<li>' . esc_html( $product_image->get_error_message() ) . '</li>';
				}
			}

			if ( ! empty( $args['image_gallery'] ) && is_array( $args['image_gallery'] ) ) {
				foreach ( $args['image_gallery'] as $gallery_image ) {
					$validated_gallery_image = $this->validate_product_by_user_image_upload( $gallery_image );
					if ( is_wp_error( $validated_gallery_image ) ) {
						$errors .= '<li>' . esc_html( $validated_gallery_image->get_error_message() ) . '</li>';
						break;
					}
				}
			}
			return ( '' === $errors ) ? true : $errors;
		}

		/**
		 * Maybe_add_taxonomy_field.
		 *
		 * @version 2.8.0
		 * @since   2.8.0
		 * @param array        $atts The user defined shortcode atts.
		 * @param array        $args The user defined shortcode args.
		 * @param int | string $option_id The user defined shortcode option_id.
		 * @param int | string $taxonomy_id The user defined shortcode taxonomy_id.
		 * @param string       $title The user defined shortcode title.
		 * @param string       $input_style The user defined shortcode input_style.
		 * @param string       $required_mark_html_template The user defined shortcode required_mark_html_template.
		 * @param array        $table_data The user defined shortcode table_data.
		 */
		public function maybe_add_taxonomy_field( $atts, $args, $option_id, $taxonomy_id, $title, $input_style, $required_mark_html_template, $table_data ) {
			if ( 'yes' === $atts[ $option_id . '_enabled' ] ) {
				$product_taxonomies = get_terms(
					array(
						'taxonomy'   => $taxonomy_id,
						'orderby'    => 'name',
						'hide_empty' => false,
					)
				);
				if ( is_wp_error( $product_taxonomies ) ) {
					return $table_data;
				}
				$required_html                        = ( 'yes' === $atts[ $option_id . '_required' ] ) ? ' required' : '';
				$required_mark_html                   = ( 'yes' === $atts[ $option_id . '_required' ] ) ? $required_mark_html_template : '';
				$current_product_taxonomies           = ( 0 !== $atts['product_id'] ) ? get_the_terms( $atts['product_id'], $taxonomy_id ) : $args[ $option_id ];
				$product_taxonomies_as_select_options = '';
				foreach ( $product_taxonomies as $product_taxonomy ) {
					$selected = '';
					if ( ! empty( $current_product_taxonomies ) ) {
						foreach ( $current_product_taxonomies as $current_product_taxonomy ) {
							if ( is_object( $current_product_taxonomy ) ) {
								$current_product_taxonomy = $current_product_taxonomy->slug;
							}
							$selected .= selected( $current_product_taxonomy, $product_taxonomy->slug, false );
						}
					}
					$product_taxonomies_as_select_options .= '<option value="' . $product_taxonomy->slug . '" ' . $selected . '>' . $product_taxonomy->name . '</option>';
				}
				$table_data[] = array(
					'<label for="wcj_add_new_product_' . $option_id . '">' . $title . $required_mark_html . '</label>',
					'<select' . $required_html . ' multiple style="' . $input_style . '" id="wcj_add_new_product_' . $option_id . '" name="wcj_add_new_product_' . $option_id . '[]">' .
					$product_taxonomies_as_select_options .
					'</select>',
				);
			}
			return $table_data;
		}

		/**
		 * Wcj_product_add_new.
		 *
		 * @version 7.2.6
		 * @since   2.5.0
		 * @todo    `multipart` only if image
		 * @param array $atts The user defined shortcode atts.
		 */
		public function wcj_product_add_new( $atts ) {
			// Allowed User-roles.
			$allowed_user_roles = array( 'administrator', 'shop_manager', 'customer' );

			if ( function_exists( 'wcj_get_current_user_all_roles' ) ) {
				// Current user role.
				$current_user_role = wcj_get_current_user_all_roles();

				if ( isset( $current_user_role ) && ! empty( $current_user_role ) ) {
					// Initialize a result array.
					$authorized_user = array();

					// Loop through the values to check.
					foreach ( $current_user_role as $user_role ) {
						if ( in_array( $user_role, $allowed_user_roles, true ) ) {
							// Value exists in the array.
							$authorized_user[] = $user_role;
						}
					}

					// Check the result.
					if ( empty( $authorized_user ) ) {
						return false;
					}
				} else {
					return false; // Executes if $current_user_role is empty.
				}
			} else {
				return false;
			}

			$wpnonce           = isset( $_REQUEST['wcj_add_new_product-nonce'] ) ? wp_verify_nonce( sanitize_key( $_REQUEST['wcj_add_new_product-nonce'] ), 'wcj_add_new_product' ) : false;
			$header_html       = '';
			$notice_html       = '';
			$input_fields_html = '';
			$footer_html       = '';

			$image                       = '';
			$image_upload_errors         = array();
			$image_gallery               = array();
			$image_gallery_upload_errors = array();
			$is_submitting_product       = $wpnonce && isset( $_REQUEST['wcj_add_new_product'] );

			if ( $is_submitting_product ) {
				if ( 'yes' === $atts['image_enabled'] ) {
					$product_image_upload = $this->get_validated_product_by_user_image_uploads( 'wcj_add_new_product_image' );
					$image                = ! empty( $product_image_upload['files'] ) ? reset( $product_image_upload['files'] ) : '';
					$image_upload_errors  = $product_image_upload['errors'];
				} elseif ( $this->has_product_by_user_uploaded_file( 'wcj_add_new_product_image' ) ) {
					$image_upload_errors[] = __( 'Image uploads are not enabled for this form.', 'woocommerce-jetpack' );
				}

				if ( 'yes' === $atts['image_gallery_enabled'] ) {
					$gallery_image_upload        = $this->get_validated_product_by_user_image_uploads( 'wcj_add_new_product_gallery_image' );
					$image_gallery               = $gallery_image_upload['files'];
					$image_gallery_upload_errors = $gallery_image_upload['errors'];
				} elseif ( $this->has_product_by_user_uploaded_file( 'wcj_add_new_product_gallery_image' ) ) {
					$image_gallery_upload_errors[] = __( 'Image gallery uploads are not enabled for this form.', 'woocommerce-jetpack' );
				}
			}

			$args = array(
				'title'                       => ( isset( $_REQUEST['wcj_add_new_product_title'] ) ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_title'] ) ) ) : '',
				'desc'                        => isset( $_REQUEST['wcj_add_new_product_desc'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_desc'] ) ) ) : '',
				'short_desc'                  => isset( $_REQUEST['wcj_add_new_product_short_desc'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_short_desc'] ) ) ) : '',
				'regular_price'               => isset( $_REQUEST['wcj_add_new_product_regular_price'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_regular_price'] ) ) ) : '',
				'sale_price'                  => isset( $_REQUEST['wcj_add_new_product_sale_price'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_sale_price'] ) ) ) : '',
				'external_url'                => isset( $_REQUEST['wcj_add_new_product_external_url'] ) ? esc_url( sanitize_text_field( wp_unslash( $_REQUEST['wcj_add_new_product_external_url'] ) ) ) : '',
				'cats'                        => isset( $_REQUEST['wcj_add_new_product_cats'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_REQUEST['wcj_add_new_product_cats'] ) ) : array(),
				'image'                       => $image,
				'image_upload_errors'         => $image_upload_errors,
				'image_gallery'               => $image_gallery,
				'image_gallery_upload_errors' => $image_gallery_upload_errors,
				'category'                    => isset( $_POST['wcj_add_new_product_category'] ) ? sanitize_text_field( wp_unslash( $_POST['wcj_add_new_product_category'] ) ) : '',
				'tags'                        => isset( $_POST['wcj_add_new_product_tags'] ) ? sanitize_text_field( wp_unslash( $_POST['wcj_add_new_product_tags'] ) ) : '',
				'type'                        => isset( $_POST['wcj_add_new_product_type'] ) ? sanitize_text_field( wp_unslash( $_POST['wcj_add_new_product_type'] ) ) : 'simple',
			);
			for ( $i = 1; $i <= $this->the_atts['custom_taxonomies_total']; $i++ ) {
				$param_id                        = 'wcj_add_new_product_custom_taxonomy_' . $i;
				$args[ 'custom_taxonomy_' . $i ] = isset( $_REQUEST[ $param_id ] ) ? sanitize_text_field( wp_unslash( $_REQUEST[ $param_id ] ) ) : array();
			}

			if ( $wpnonce && isset( $_REQUEST['wcj_add_new_product'] ) ) {
				$validate_args = $this->validate_args( $args, $atts );
				if ( true === $validate_args ) {
					$result = $this->wc_add_new_product( $args, $atts );
					if ( 0 === $result ) {
						// Error.
						$notice_html .= '<div class="woocommerce"><ul class="woocommerce-error"><li>' . __( 'Error!', 'woocommerce-jetpack' ) . '</li></ul></div>';
					} elseif ( 0 === $atts['product_id'] ) {
						// Success - Added.
						$notice_html .= '<div class="woocommerce"><div class="woocommerce-message">' .
							str_replace(
								'%product_title%',
								$args['title'],
								get_option(
									'wcj_product_by_user_message_product_successfully_added',
									__( '"%product_title%" successfully added!', 'woocommerce-jetpack' )
								)
							) .
							'</div></div>';
					} else {
						// Success - Edited.
						$notice_html .= '<div class="woocommerce"><div class="woocommerce-message">' .
							str_replace(
								'%product_title%',
								$args['title'],
								get_option(
									'wcj_product_by_user_message_product_successfully_edited',
									__( '"%product_title%" successfully edited!', 'woocommerce-jetpack' )
								)
							) .
							'</div></div>';
					}
				} else {
					$notice_html .= '<div class="woocommerce"><ul class="woocommerce-error">' . $validate_args . '</ul></div>';
				}
			}

			if ( isset( $_GET['wcj_edit_product_image_delete'] ) ) {
				$product_id   = absint( wp_unslash( $_GET['wcj_edit_product_image_delete'] ) );
				$delete_nonce = isset( $_GET['wcj_edit_product_image_delete_nonce'] ) ? sanitize_key( wp_unslash( $_GET['wcj_edit_product_image_delete_nonce'] ) ) : '';
				$user_id      = get_current_user_id();
				if (
					$product_id > 0 &&
					$user_id > 0 &&
					wp_verify_nonce( $delete_nonce, 'wcj_edit_product_image_delete_' . $product_id ) &&
					'product' === get_post_type( $product_id )
				) {
					$post_author_id = (int) get_post_field( 'post_author', $product_id );
					if ( $user_id !== $post_author_id ) {
						echo '<p>' . esc_html__( 'Wrong user ID!', 'woocommerce-jetpack' ) . '</p>';
					} else {
						$image_id = (int) get_post_thumbnail_id( $product_id );
						delete_post_thumbnail( $product_id );
						if ( $image_id > 0 && $this->can_permanently_delete_product_attachment( $image_id, $product_id, $user_id ) ) {
							wp_delete_attachment( $image_id, true );
						}
					}
				}
			}

			if ( 0 !== $atts['product_id'] ) {
				$this->the_product = wc_get_product( $atts['product_id'] );
			}

			$header_html .= '<h3>';
			$header_html .= ( 0 === $atts['product_id'] ) ? __( 'Add New Product', 'woocommerce-jetpack' ) : __( 'Edit Product', 'woocommerce-jetpack' );
			$header_html .= '</h3>';
			$header_html .= '<form method="post" action="' . esc_url( remove_query_arg( array( 'wcj_edit_product_image_delete', 'wcj_edit_product_image_delete_nonce', 'wcj_delete_product', 'wcj_delete_product-nonce' ) ) ) .
				'" enctype="multipart/form-data">';

			$required_mark_html_template = '&nbsp;<abbr class="required" title="' . __( 'required', 'woocommerce-jetpack' ) . '">*</abbr>';

			$price_step = sprintf( '%f', ( 1 / pow( 10, wcj_get_option( 'wcj_product_by_user_price_step', wcj_get_option( 'woocommerce_price_num_decimals', 2 ) ) ) ) );

			$table_data   = array();
			$input_style  = 'width:100%;';
			$table_data[] = array(
				'<label for="wcj_add_new_product_title">' . __( 'Title', 'woocommerce-jetpack' ) . $required_mark_html_template . '</label>',
				'<input required type="text" style="' . $input_style . '" id="wcj_add_new_product_title" name="wcj_add_new_product_title" value="' . ( ( 0 !== $atts['product_id'] ) ?
					$this->the_product->get_title() : $args['title'] ) . '">',
			);
			if ( 'yes' === $atts['desc_enabled'] ) {
				$required_html      = ( 'yes' === $atts['desc_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['desc_required'] ) ? $required_mark_html_template : '';
				$table_data[]       = array(
					'<label for="wcj_add_new_product_desc">' . __( 'Description', 'woocommerce-jetpack' ) . $required_mark_html . '</label>',
					'<textarea' . $required_html . ' style="' . $input_style . '" id="wcj_add_new_product_desc" name="wcj_add_new_product_desc">' . ( ( 0 !== $atts['product_id'] ) ?
						get_post_field( 'post_content', $atts['product_id'] ) : $args['desc'] ) . '</textarea>',
				);
			}
			if ( 'yes' === $atts['short_desc_enabled'] ) {
				$required_html      = ( 'yes' === $atts['short_desc_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['short_desc_required'] ) ? $required_mark_html_template : '';
				$table_data[]       = array(
					'<label for="wcj_add_new_product_short_desc">' . __( 'Short Description', 'woocommerce-jetpack' ) . $required_mark_html . '</label>',
					'<textarea' . $required_html . ' style="' . $input_style . '" id="wcj_add_new_product_short_desc" name="wcj_add_new_product_short_desc">' .
					( ( 0 !== $atts['product_id'] ) ? get_post_field( 'post_excerpt', $atts['product_id'] ) : $args['short_desc'] ) . '</textarea>',
				);
			}
			if ( 'yes' === $atts['image_enabled'] ) {
				$required_html      = ( 'yes' === $atts['image_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['image_required'] ) ? $required_mark_html_template : '';
				$new_image_field    = '<input' . $required_html . ' type="file" id="wcj_add_new_product_image" name="wcj_add_new_product_image" accept="image/*">';
				if ( 0 !== $atts['product_id'] ) {
					$the_field = ( 0 === (int) get_post_thumbnail_id( $atts['product_id'] ) ) ?
						$new_image_field :
						'<a href="' . esc_url(
							add_query_arg(
								array(
									'wcj_edit_product_image_delete'       => absint( $atts['product_id'] ),
									'wcj_edit_product_image_delete_nonce' => wp_create_nonce( 'wcj_edit_product_image_delete_' . absint( $atts['product_id'] ) ),
								)
							)
						) . '" onclick="return confirm(\'' .
						esc_js( __( 'Are you sure?', 'woocommerce-jetpack' ) ) . '\')">' . esc_html__( 'Delete', 'woocommerce-jetpack' ) . '</a><br>' .
						get_the_post_thumbnail( $atts['product_id'], array( 50, 50 ), array( 'class' => 'alignleft' ) );
				} else {
					$the_field = $new_image_field;
				}
				$table_data[] = array(
					'<label for="wcj_add_new_product_image">' . __( 'Image', 'woocommerce-jetpack' ) . $required_mark_html . '</label>',
					$the_field,
				);
			}
			if ( 'yes' === $atts['regular_price_enabled'] ) {
				$required_html      = ( 'yes' === $atts['regular_price_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['regular_price_required'] ) ? $required_mark_html_template : '';
				$table_data[]       = array(
					'<label for="wcj_add_new_product_regular_price">' . __( 'Regular Price', 'woocommerce-jetpack' ) . $required_mark_html . '</label>',
					'<input' . $required_html . ' type="number" min="0" step="' . $price_step . '" id="wcj_add_new_product_regular_price" name="wcj_add_new_product_regular_price" value="' .
					( ( 0 !== $atts['product_id'] ) ? get_post_meta( $atts['product_id'], '_regular_price', true ) : $args['regular_price'] ) . '">',
				);
			}
			if ( 'yes' === $atts['sale_price_enabled'] ) {
				$required_html      = ( 'yes' === $atts['sale_price_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['sale_price_required'] ) ? $required_mark_html_template : '';
				$table_data[]       = array(
					'<label for="wcj_add_new_product_sale_price">' . __( 'Sale Price', 'woocommerce-jetpack' ) . $required_mark_html . '</label>',
					'<input' . $required_html . ' type="number" min="0" step="' . $price_step . '" id="wcj_add_new_product_sale_price" name="wcj_add_new_product_sale_price" value="' .
					( ( 0 !== $atts['product_id'] ) ? get_post_meta( $atts['product_id'], '_sale_price', true ) : $args['sale_price'] ) . '">',
				);
			}
			if ( 'yes' === $atts['external_url_enabled'] ) {
				$required_html      = ( 'yes' === $atts['external_url_required'] ) ? ' required' : '';
				$required_mark_html = ( 'yes' === $atts['external_url_required'] ) ? $required_mark_html_template : '';
				$table_data[]       = array(
					'<label for="wcj_add_new_product_external_url">' . __( 'Product URL', 'woocommerce-jetpack' ) . $required_mark_html_template . '</label>',
					'<input' . $required_html . ' style="' . $input_style . '" type="url" id="wcj_add_new_product_external_url" name="wcj_add_new_product_external_url" value="' .
					( ( 0 !== $atts['product_id'] ) ? get_post_meta( $atts['product_id'], '_product_url', true ) : $args['external_url'] ) . '">',
				);
			}
			$table_data = $this->maybe_add_taxonomy_field(
				$atts,
				$args,
				'cats',
				'product_cat',
				__( 'Categories', 'woocommerce-jetpack' ),
				$input_style,
				$required_mark_html_template,
				$table_data
			);
			$table_data = $this->maybe_add_taxonomy_field(
				$atts,
				$args,
				'tags',
				'product_tag',
				__( 'Tags', 'woocommerce-jetpack' ),
				$input_style,
				$required_mark_html_template,
				$table_data
			);
			for ( $i = 1; $i <= $this->the_atts['custom_taxonomies_total']; $i++ ) {
				$table_data = $this->maybe_add_taxonomy_field(
					$atts,
					$args,
					'custom_taxonomy_' . $i,
					$atts[ 'custom_taxonomy_' . $i . '_id' ],
					$atts[ 'custom_taxonomy_' . $i . '_title' ],
					$input_style,
					$required_mark_html_template,
					$table_data
				);
			}

			$input_fields_html .= wcj_get_table_html(
				$table_data,
				array(
					'table_class'        => 'widefat',
					'table_heading_type' => 'vertical',
				)
			);

			$footer_html .= '<input type="submit" class="button" name="wcj_add_new_product" value="' . ( ( 0 === $atts['product_id'] ) ?
				__( 'Add', 'woocommerce-jetpack' ) : __( 'Edit', 'woocommerce-jetpack' ) ) . '">';
			$footer_html .= wp_nonce_field( 'wcj_add_new_product', 'wcj_add_new_product-nonce', true, false );
			$footer_html .= '</form>';

			return $notice_html . $header_html . $input_fields_html . $footer_html;
		}
	}

endif;

return new WCJ_Products_Add_Form_Shortcodes();
