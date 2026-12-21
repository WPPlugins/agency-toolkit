<?php
// Standard WP check if direct
defined( 'ABSPATH' ) || exit;

function inspry_toolkit_general_options_html(){

    global $toolkit_options;
    $admins = get_users( array( 'role' => 'administrator', 'order' => 'ASC', 'orderby' => 'ID' ) );
    ?>
<div id="first-panel" class="atp-panel active" data-id="radio1">
    <div class="atp-top-content">
        <h2 class="atp-sub-head">General</h2>
        <p><i>Disclaimer</i>: Since many of these options change the fundamental settings of your WordPress install, we
            recommend testing thoroughly to ensure there are no unintended consequences. </p>
    </div>

    <?php
            foreach ( $toolkit_options as $option ) {
                // Get checked option
                $checked = get_option( 'inspry_toolkit_' . $option["name"] );

                // Determine if checked or not
                if ( $checked == 1 ) {
                    $checked = 'checked';
                } else {
                    $checked = '';
            }?>
    <div class="atp-form-grid">
        <div class="atp-label">
            <?php echo esc_html( $option["description"] ); ?>
            <span class="atp-tooltip" data-tip="<?php echo esc_attr( $option['details'] ); ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 14 14" fill="none">
                    <path
                        d="M5.30252 5.25C5.43966 4.86014 5.71036 4.5314 6.06666 4.322C6.42296 4.11259 6.84188 4.03605 7.24921 4.10592C7.65654 4.17578 8.026 4.38756 8.29215 4.70373C8.5583 5.01989 8.70397 5.42006 8.70335 5.83333C8.70335 7 6.95335 7.58333 6.95335 7.58333M7.00002 9.91667H7.00585M12.8334 7C12.8334 10.2217 10.2217 12.8333 7.00002 12.8333C3.77836 12.8333 1.16669 10.2217 1.16669 7C1.16669 3.77834 3.77836 1.16667 7.00002 1.16667C10.2217 1.16667 12.8334 3.77834 12.8334 7Z"
                        stroke="#667085" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                </svg>
            </span>
        </div>
        <div class="atp-label-content">
            <div class="atp-check-box-design atp-main-check-box">

                <input type="checkbox" id="<?php echo esc_attr( 'inspry_toolkit_' . $option["name"] ); ?>"
                    name="<?php echo esc_attr( 'inspry_toolkit_' . $option["name"] ); ?>" value="1"
                    <?php checked( 1, get_option( 'inspry_toolkit_' . $option["name"] ), false ); ?>
                    <?php echo esc_html( $checked ); ?> />
                <label for="<?php echo esc_attr( 'inspry_toolkit_' . $option["name"] ); ?>"> Enabled </label>
            </div>
            <?php
                        switch ( $option['name'] ){

                            case 'backend_footer':?>

            <div class="atp-form-control inspry_toolkit_backend_footer_custom_option">
                <label for="">Agency Name</label>
                <input type="text" name="inspry_toolkit_backend_footer_agency_name" placeholder="e.g. Agency"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_backend_footer_agency_name' ) ); ?>" required>
            </div>
            <div class="atp-form-control inspry_toolkit_backend_footer_custom_option">
                <label for="">Agency URL</label>
                <input type="url" name="inspry_toolkit_backend_footer_agency_url"
                    placeholder="e.g. https://www.agency.com/"
                    value="<?php echo esc_url( get_option( 'inspry_toolkit_backend_footer_agency_url' ) ); ?>" required>
            </div>
            <div class="atp-form-control inspry_toolkit_backend_footer_custom_option">
                <label for="">Agency Email</label>
                <input type="email" name="inspry_toolkit_backend_footer_agency_email"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_backend_footer_agency_email' ) ); ?>"
                    placeholder="e.g. support@agency.com" required />
            </div><?php

                            break;

                            case 'backend_logo':?>

            <div class="atp-form-control inspry_toolkit_backend_logo_custom_option">
                <label for="">Logo Image URL</label>
                <input type="text" name="inspry_toolkit_backend_logo_image" id="inspry_toolkit_backend_logo_image"
                    value="<?php echo esc_url( get_option( 'inspry_toolkit_backend_logo_image' ) ); ?>" />
                <input type="button" id="upload_backend_logo_image_button" class="button-primary"
                    value="Choose from media library" />
            </div><?php

                            break;

                            case 'limit_admins': ?>

            <div class="atp-form-control inspry_toolkit_limit_admins_custom_option">
                <label for="">Select Users</label>
                <select name="inspry_toolkit_limit_admins_list[]" class="js-select2-multi user" multiple="multiple">

                    <?php foreach ( $admins as $admin ) { ?>

                    <option value="<?php echo esc_attr( $admin->ID ); ?>" <?php if ( !empty( get_option( 'inspry_toolkit_limit_admins_list' ) ) ) {
                                                    if ( in_array( $admin->ID, get_option( 'inspry_toolkit_limit_admins_list' ) ) ) {
                                                        echo esc_attr( 'selected="selected"' );
                                                    }
                                                } ?>><?php echo esc_html( $admin->user_login ); ?></option>

                    <?php } ?>
                </select>
            </div><?php
                            break;

                            case 'maintenance_mode':?>

            <div class="atp-form-control inspry_toolkit_maintenance_mode_custom_option">
                <label for="">Maintenance Mode Heading</label>
                <input type="text" name="inspry_toolkit_maintenance_mode_heading"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_maintenance_mode_heading' ) ); ?>"
                    placeholder="Maintenance mode heading" />
            </div>
            <div class="atp-form-control inspry_toolkit_maintenance_mode_custom_option">
                <label for="">Maintenance Mode Body</label>
                <input type="text" name="inspry_toolkit_maintenance_mode_sentence"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_maintenance_mode_sentence' ) ); ?>"
                    placeholder="[Site Name] is under maintenance. Please check back later." />
            </div><?php
                            break;

                            case 'remove_site_health':?>

            <div class="atp-form-control inspry_toolkit_remove_site_health_custom_option">
                <label for="">Select users</label>
                <select name="inspry_toolkit_remove_site_health_user_list[]" multiple="multiple"
                    class="js-select2-multi user">

                    <?php foreach ( $admins as $admin ) { ?>
                    <option value="<?php echo esc_attr( $admin->ID ); ?>" <?php if ( !empty( get_option( 'inspry_toolkit_remove_site_health_user_list' ) ) ) {
                                                        if ( in_array( $admin->ID, get_option( 'inspry_toolkit_remove_site_health_user_list') ) ) {
                                                            echo esc_attr( 'selected="selected"' );
                                                        }
                                                    } ?>><?php echo esc_html( $admin->user_login ); ?></option>
                    <?php }  ?>

                </select>
            </div><?php

                            break;

                            case 'staging_protection':
                                $inspry_staging = inspry_toolkit_staging_detect();
                                $inspry_states  = array(
                                    'staging'    => 'Staging copy',
                                    'temporary'  => 'Temporary address (not the live site)',
                                    'production' => 'Live site',
                                );
                                ?>

            <div class="atp-form-control inspry_toolkit_staging_protection_custom_option">
                <label>This site is treated as</label>
                <p><strong><?php echo esc_html( $inspry_states[ $inspry_staging['state'] ] ); ?></strong> (<?php echo esc_html( $inspry_staging['host'] ); ?>). <?php echo esc_html( $inspry_staging['reason'] ); ?></p>
            </div>
            <div class="atp-form-control inspry_toolkit_staging_protection_custom_option">
                <label for="inspry_toolkit_staging_protection_live_domain">Live site domain</label>
                <input type="text" id="inspry_toolkit_staging_protection_live_domain" name="inspry_toolkit_staging_protection_live_domain" placeholder="www.example.com"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_staging_protection_live_domain' ) ); ?>" />
                <p class="description">This address is never treated as staging, whatever else matches. Not included in settings exports.</p>
            </div>
            <div class="atp-form-control inspry_toolkit_staging_protection_custom_option">
                <label for="inspry_toolkit_staging_protection_marked_hosts">Addresses marked as staging</label>
                <input type="text" id="inspry_toolkit_staging_protection_marked_hosts" name="inspry_toolkit_staging_protection_marked_hosts" placeholder="mysitestg.wpengine.com"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_staging_protection_marked_hosts' ) ); ?>" />
                <p class="description">For hosts that do not mark their staging sites (WP Engine). Separate several with commas. A mark only applies while the site is configured with that address, so a database copied to the live site does not carry it. Not included in settings exports.</p>
            </div>
            <?php
                break;

                            case 'ai_readiness':
                                $inspry_ai_notes = array(
                                    'not_public'     => 'Nothing is published: this site is hidden from search engines, or a maintenance or coming soon screen covers it.',
                                    'not_live'       => 'Nothing is published: this is not the live site (see Staging protection).',
                                    'not_applicable' => 'Nothing is published: this site is in a subdirectory, and crawlers read these files only at the root of the domain.',
                                );
                                $inspry_ai_site  = inspry_toolkit_ai_site_stand_down();
                                $inspry_ai_rest  = get_option( 'inspry_toolkit_ai_last_rest_change' );
                                $inspry_ai_who   = is_array( $inspry_ai_rest ) && isset( $inspry_ai_rest['user'] ) && is_scalar( $inspry_ai_rest['user'] ) ? (string) $inspry_ai_rest['user'] : '';
                                ?>

            <div class="atp-form-control inspry_toolkit_ai_readiness_custom_option">
                <?php if ( isset( $inspry_ai_notes[ $inspry_ai_site ] ) ) { ?>
                <p><strong><?php echo esc_html( $inspry_ai_notes[ $inspry_ai_site ] ); ?></strong></p>
                <?php } elseif ( inspry_toolkit_ai_physical_file( 'robots.txt' ) ) { ?>
                <p><strong>This site has its own robots.txt file, so WordPress does not build one and this setting cannot add to it.</strong> Add these lines at the end of that file by hand:</p>
                <pre><?php echo esc_html( trim( inspry_toolkit_ai_robots_block() ) ); ?></pre>
                <?php } elseif ( ! inspry_toolkit_ai_root_addresses_work() ) { ?>
                <p><strong>WordPress cannot answer /robots.txt or /llms.txt on this site</strong> because its permalinks are set to "Plain". Choose any other setting under Settings &gt; Permalinks.</p>
                <?php } ?>
                <?php if ( is_array( $inspry_ai_rest ) && ! empty( $inspry_ai_rest['time'] ) ) { ?>
                <p class="description">Last changed through the REST route by <?php echo esc_html( $inspry_ai_who ); ?> on <?php echo esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $inspry_ai_rest['time'] + (int) ( (float) get_option( 'gmt_offset' ) * HOUR_IN_SECONDS ) ) ); ?>.</p>
                <?php } ?>
            </div>
            <div class="atp-form-control inspry_toolkit_ai_readiness_custom_option">
                <label for="inspry_toolkit_ai_readiness_llms_txt"><input type="checkbox" style="width:auto;margin-right:6px;box-shadow:none !important;" id="inspry_toolkit_ai_readiness_llms_txt" name="inspry_toolkit_ai_readiness_llms_txt" value="1"
                    <?php checked( true, inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_ai_readiness_llms_txt' ) ) ); ?> /> Publish /llms.txt, a short guide to this site for AI assistants</label>
                <p class="description">Lists the pages in the main menu (the top-level pages when the menu names none), the latest posts and the product categories. Pages kept out of search results in Yoast SEO or Rank Math, password protected pages and account pages are left out. With another SEO plugin, or a membership, course or wholesale plugin, only the home page is listed. Another plugin's llms.txt is never replaced.</p>
            </div>
            <div class="atp-form-control inspry_toolkit_ai_readiness_custom_option">
                <label for="inspry_toolkit_ai_readiness_summary">One-line summary for /llms.txt</label>
                <input type="text" id="inspry_toolkit_ai_readiness_summary" name="inspry_toolkit_ai_readiness_summary" maxlength="200" placeholder="What the business does, for whom and where"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_ai_readiness_summary' ) ); ?>" />
                <p class="description">Public. Left empty, the site's tagline is used.</p>
            </div>
            <div class="atp-form-control inspry_toolkit_ai_readiness_custom_option">
                <label for="inspry_toolkit_ai_readiness_identity"><input type="checkbox" style="width:auto;margin-right:6px;box-shadow:none !important;" id="inspry_toolkit_ai_readiness_identity" name="inspry_toolkit_ai_readiness_identity" value="1"
                    <?php checked( true, inspry_toolkit_settings_is_on( get_option( 'inspry_toolkit_ai_readiness_identity' ) ) ); ?> /> Publish the business name and logo as structured data on the home page</label>
                <p class="description">Not published when Yoast SEO or Rank Math already publishes one, or when another SEO plugin is active.</p>
            </div>
            <div class="atp-form-control inspry_toolkit_ai_readiness_custom_option">
                <label for="inspry_toolkit_ai_readiness_business_name">Business name</label>
                <input type="text" id="inspry_toolkit_ai_readiness_business_name" name="inspry_toolkit_ai_readiness_business_name" maxlength="200" placeholder="Example Company LLC"
                    value="<?php echo esc_attr( get_option( 'inspry_toolkit_ai_readiness_business_name' ) ); ?>" />
                <p class="description">Public. The business's real name, not the site title. Nothing is published without it. These settings are not included in settings exports.</p>
            </div>
            <?php
                break;
            }
            ?>
        </div>
    </div>
    <?php }?>
</div>
<?php
}
