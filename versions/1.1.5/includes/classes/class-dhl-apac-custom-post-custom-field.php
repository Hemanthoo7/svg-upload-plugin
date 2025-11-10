<?php
/**
 * Alogleap Technologies Pvt Ltd DHL eCommerce APAC custom Fields
 *
 * @package dhl-ecommerce-apac
 * @since   1.0
 * @license GPLv3 or later
 *
 * Note: This file handles custom fields for the pickup account post type.
 * It is not related to WooCommerce orders, so no HPOS changes are required.
 */

/**
 * Exit if accessed directly.
 */
if (!defined('ABSPATH')) {exit;}

/**
 * Main Alogleap Technologies Pvt Ltd DHL Ecommerce APAC custom field.
 *
 * @class DHL_APAC_Pickup_Account_Custom_Field
 */
if (!class_exists('DHL_APAC_Pickup_Account_Custom_Field')) {

    class DHL_APAC_Pickup_Account_Custom_Field
    {

        /**
         * Alogleap Technologies Pvt Ltd DHL Ecommerce APAC custom post types constructor.
         */
        public function __construct()
        {

            add_action('add_meta_boxes', array($this, 'dhl_apac_pickup_account_add_custom_field'));
            add_action('save_post', array($this, 'dhl_apac_pickup_account_post_type_save_custom_field'));
        }

        /**
         * Alogleap Technologies Pvt Ltd DHL Ecommerce APAC Post custom field.
         */
        public function dhl_apac_pickup_account_add_custom_field($post_type)
        {

            /**
             * Algoleap Limit meta box to certain post types.
             */
            $post_types = array('him_pickup_account');

            if (in_array($post_type, $post_types)) {
                add_meta_box(
                    'him_jobs_box',
                    __('Pickup Account Information', 'dhl-ecommerce-apac'),
                    [$this, 'dhl_apac_pickup_account_post_render_meta_box_content'],
                    $post_type,
                    'advanced',
                    'high'
                );
            }

        }

        /**
         * Algoleap pickup account save the meta when the post is saved.
         */
        public function dhl_apac_pickup_account_post_type_save_custom_field($post_id) 
        {
            // Bail early if doing autosave.
            if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
                return;
            }

            // Verify nonce.
            if (!isset($_POST['him_pickup_account_post_inner_custom_box_nonce']) ||
                !wp_verify_nonce($_POST['him_pickup_account_post_inner_custom_box_nonce'], 'him_pickup_account_post_inner_custom_box')) {
                return;
            }

            // Validate post type.
            $post_type = isset($_POST['post_type']) ? sanitize_text_field($_POST['post_type']) : '';
            if ($post_type !== 'him_pickup_account') {
                return;
            }

            // Check permissions.
            if (!current_user_can('edit_post', $post_id)) {
                return;
            }

            // Sanitize and save meta fields.
            $fields = [
                '_him_pickup_account_field'     => 'him_pickup_account_field',
                '_him_pickup_your_name_field'   => 'him_pickup_your_name_field',
                '_him_address_one_field'        => 'him_address_one_field',
                '_him_address_two_field'        => 'him_address_two_field',
                '_him_address_three_field'      => 'him_address_three_field',
                '_him_city_field'               => 'him_city_field',
                '_him_state_field'              => 'him_state_field',
                '_him_district_field'           => 'him_district_field',
                '_him_postcode_field'           => 'him_postcode_field',
                '_him_phone_field'              => 'him_phone_field',
                '_him_email_field'              => 'him_email_field',
                '_him_default_address_field'    => 'him_default_address_field',
            ];

            foreach ($fields as $meta_key => $input_key) {
                $value = isset($_POST[$input_key]) ? (
                    $input_key === 'him_email_field' ? sanitize_email($_POST[$input_key]) : sanitize_text_field($_POST[$input_key])
                ) : '';
                // Truncate company name and address fields to 30 characters
                if (in_array($input_key, ['him_pickup_your_name_field', 'him_address_one_field', 'him_address_two_field', 'him_address_three_field', 'him_city_field', 'him_state_field', 'him_district_field'])) {
                    $value = $this->truncate_field($value);
                }
                update_post_meta($post_id, $meta_key, $value);
            }
        }

        /**
         * Truncate text to 30 characters safely.
         *
         * @param string|null $value
         * @return string|null
         */
        private function truncate_field($value) {
            if (empty($value)) {
                return null;
            }
            $value = trim($value);
            return (strlen($value) > 30) ? substr($value, 0, 30) : $value;
        }

        /**
         * Jobs render meta box content.
         */
        public function dhl_apac_pickup_account_post_render_meta_box_content($post) 
		{
            wp_nonce_field('him_pickup_account_post_inner_custom_box', 'him_pickup_account_post_inner_custom_box_nonce');

            $meta_keys = [
                'him_pickup_account_field',
                'him_pickup_your_name_field',
                'him_address_one_field',
                'him_address_two_field',
                'him_address_three_field',
                'him_city_field',
                'him_state_field',
                'him_district_field',
                'him_postcode_field',
                'him_phone_field',
                'him_email_field',
                'him_default_address_field',
            ];

            foreach ($meta_keys as $key) {
                ${$key} = get_post_meta($post->ID, "_{$key}", true);
            }

            // Display the form, using the current value.
            ?>
			 <div class="h-container-fluid h-frm">
				<div class="h-row">
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_pickup_account_field">
								<?php esc_html_e('Pickup Account Number', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_pickup_account_field" name="him_pickup_account_field" value="<?php echo esc_attr($him_pickup_account_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_pickup_your_name_field">
								<?php esc_html_e('Pickup Account Name', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_pickup_your_name_field" name="him_pickup_your_name_field" value="<?php echo esc_attr($him_pickup_your_name_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_address_one_field">
								<?php esc_html_e('Address Line 1', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_address_one_field" name="him_address_one_field" value="<?php echo esc_attr($him_address_one_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_address_two_field">
								<?php esc_html_e('Address Line 2', 'dhl-ecommerce-apac');?>
							</label>
							<input type="text" class="form-control" id="him_address_two_field" name="him_address_two_field" value="<?php echo esc_attr($him_address_two_field); ?>" />
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_address_three_field">
								<?php esc_html_e('Address Line 3', 'dhl-ecommerce-apac');?>
							</label>
							<input type="text" class="form-control" id="him_address_three_field" name="him_address_three_field" value="<?php echo esc_attr($him_address_three_field); ?>"/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_city_field">
							<?php esc_html_e('City', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" id="him_city_field" class="form-control" name="him_city_field" value="<?php echo esc_attr($him_city_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_state_field">
							<?php esc_html_e('State', 'dhl-ecommerce-apac');?>
							</label>
							<input type="text" class="form-control" id="him_state_field" name="him_state_field" value="<?php echo esc_attr($him_state_field); ?>" />
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_district_field">
							<?php esc_html_e('District', 'dhl-ecommerce-apac');?>
							</label>
							<input type="text" class="form-control" id="him_district_field" name="him_district_field" value="<?php echo esc_attr($him_district_field); ?>" />
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_postcode_field">
							<?php esc_html_e('Postcode', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_postcode_field" name="him_postcode_field" value="<?php echo esc_attr($him_postcode_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_phone_field">
							<?php esc_html_e('Phone', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_phone_field" name="him_phone_field" value="<?php echo esc_attr($him_phone_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6">
						<div class="form-group">
							<label for="him_email_field">
							<?php esc_html_e('Email', 'dhl-ecommerce-apac');?>
								<span class="required-field">*</span>
							</label>
							<input type="text" class="form-control" id="him_email_field" name="him_email_field" value="<?php echo esc_attr($him_email_field); ?>" required/>
						</div>
					</div>
					<div class="h-col-md-6 h-align-self-center">
						<div class="form-group h-mb-0">
							<label for="him_default_address_field" class="h-mb-0">
							<?php esc_html_e('Set as Default', 'dhl-ecommerce-apac');?>
							</label>
								<?php
									$checkedcheck = '';
						            if ($him_default_address_field == 'on') {
						                $checkedcheck = ' checked';
						            } else {
						                $checkedcheck = '';
						            }
					            ?>
							<input class="h-mt-0 h-ml-1" type="checkbox" id="him_default_address_field" name="him_default_address_field"<?php echo esc_attr($checkedcheck); ?>/>
						</div>
					</div>
				</div>
			</div>
			<?php
		}

    }
    new DHL_APAC_Pickup_Account_Custom_Field();
}