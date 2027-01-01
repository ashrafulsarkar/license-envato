<?php
/**
 * EnvatoLicenseApiCall()
 * EnvatoLicense Api Call handler class
 *
 * @author: Ashraful Sarkar Naiem
 * @since 1.0.0
 */

namespace LicenseEnvato\API;

use WP_Error;

class EnvatoLicenseApiCall {

    /**
     * HTTP status of the last Envato API response, 0 when there was none
     *
     * @var int
     */
    private $last_status = 0;

    /**
     * envato_token_handler()
     * 
     * @return null
     */
    public function envato_token_handler() {
        if ( !isset( $_POST['submit_envato_token'] ) ) {
            return;
        }

        // Unslash and sanitize nonce
        $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        if ( !wp_verify_nonce( $nonce, 'license_envato_envato_token' ) ) {
            wp_die( esc_html__( 'Security check failed. Please try again.', 'license-envato' ) );
        }

        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'license-envato' ) );
        }
        // Unslash and sanitize token
        $envato_token = isset( $_POST['envato_token'] ) ? sanitize_text_field( wp_unslash( $_POST['envato_token'] ) ) : '';

        $user_option_key = hash( 'crc32b', 'license_envato_envato' ) . "_user";
        $profile = get_option( $user_option_key );
        if ( $profile ) {

            $profile->account = '';
            update_option( $user_option_key, $profile );
        }

        $option_key = hash( 'crc32b', 'license_envato_envato' ) . "_token";
        update_option( $option_key, license_envato_encrypt_option( $envato_token ) );
    }

    /**
     * getAPIUserHtmlDetails()
     *
     * @return string|false
     */
    public function getAPIUserHtmlDetails() {
        $EnvatoUserInfo = $this->get_envato_userdata();
        ob_start();
        ?>
        <?php if ( empty( $EnvatoUserInfo ) ) {?>
            <div class="alert alert-danger" role="alert">
                <?php esc_html_e( "API Information is not valid or not set.", 'license-envato' );?>
            </div>
        <?php } elseif ( !empty( $EnvatoUserInfo->error ) ) {
            ?>
            <div class="alert alert-danger" role="alert">
                <?php echo wp_kses_post( $EnvatoUserInfo->error ); ?>
            </div>
            <?php
        } elseif ( !empty( $EnvatoUserInfo->error_msg ) ) {
            ?>
            <div class="alert alert-danger" role="alert">
                <?php echo wp_kses_post( $EnvatoUserInfo->error_msg ); ?>
            </div>
            <?php
        } else {
            ?>
            <div class="card">
                <h2><?php esc_html_e( 'Envato Account Details', 'license-envato' );?></h2>
                <div class="envato_account_details">
                    <div class="account_img">
                        <?php
                        $raw_image_url = isset($EnvatoUserInfo->account->image) ? $EnvatoUserInfo->account->image : '';
                        $raw_alt_text  = isset($EnvatoUserInfo->account->surname) ? $EnvatoUserInfo->account->surname : '';

                        $display_image_url = esc_url($raw_image_url);
                        $display_alt_text  = esc_attr($raw_alt_text);

                        $image_html = '';

                        if ($raw_image_url) {
                            $attachment_id = attachment_url_to_postid($raw_image_url);

                            if ($attachment_id) {
                                $image_html = wp_get_attachment_image(
                                    $attachment_id,
                                    'thumbnail',
                                    false,
                                    array('alt' => $display_alt_text, 'class' => 'card-img img-fluid')
                                );
                            }

                            if (empty($image_html)) {
                                $image_html = '<img src="' . $display_image_url . '" class="card-img img-fluid" alt="' . $display_alt_text . '">';
                            }
                        }
                        // Echo the resulting HTML, ensuring it's passed through kses for safety.
                        echo wp_kses_post($image_html);
                        ?>
                    </div>
                    <div class="account_details_info">
                        <div class="card-body">
                            <h3 class="card-title"><?php echo wp_kses_post( $EnvatoUserInfo->account->username ); ?></h3>
                            <div class="card-text">
                                <div><?php echo wp_kses_post( $EnvatoUserInfo->account->firstname . " " . $EnvatoUserInfo->account->surname ); ?></div>
                                <div><?php echo wp_kses_post( $EnvatoUserInfo->account->email ); ?></div>
                                <div><?php echo wp_kses_post( $EnvatoUserInfo->account->country ); ?></div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php do_action( 'license_envato_after_account_details' ); ?>
            </div>
            <?php
            }?>
        <?php
        return ob_get_clean();
    }

    /**
     * get_envato_userdata()
     * 
     * @return mixed
     */
    public function get_envato_userdata() {
        $option_key = hash( 'crc32b', 'license_envato_envato' ) . "_user";

        $profile = get_option( $option_key );
        if ( !empty( $profile->account->username ) ) {
            return $profile;
        }
        $url = "https://api.envato.com/v1/market/private/user/account.json";
        $json = $this->apicall( $url );
        if ( !empty( $json ) ) {
            $json = json_decode( $json );
        }
        if ( !empty( $json->account ) ) {
            $json->account->email = "";
            $json->account->username = "";

            $eurl = "https://api.envato.com/v1/market/private/user/email.json";
            $ejson = $this->apicall( $eurl );
            if ( !empty( $ejson ) ) {
                $ejson = json_decode( $ejson );
                if ( !empty( $ejson->email ) ) {
                    $json->account->email = $ejson->email;
                }

            }
            $uurl = "https://api.envato.com/v1/market/private/user/username.json";
            $ejson = $this->apicall( $uurl );
            if ( !empty( $ejson ) ) {
                $ejson = json_decode( $ejson );
                if ( !empty( $ejson->username ) ) {
                    update_option( 'license_envato_token_valid', true );
                    $json->account->username = $ejson->username;
                }

            }
        }

        update_option( $option_key, $json ) OR add_option( $option_key, $json );
        return $json;
    }

    /**
     * apicall()
     * 
     * @param $url
     * @param array $postarray
     * @return mixed
     */
    private function apicall( $url, $postarray = array() ) {

        $envato_token = $this->get_envato_token();

        if ( empty( $envato_token ) ) {
            return NULL;
        }
        $headers = ['Authorization' => ' Bearer ' . $envato_token];
        $arguments = array(
            'timeout'     => 120,
            'redirection' => 5,
            'httpversion' => '1.0',
            'blocking'    => true,
            'headers'     => $headers,
            'sslverify'   => true,
            'cookies'     => array(),
        );
        if ( is_array( $postarray ) && count( $postarray ) > 0 ) {
            $arguments['body'] = $postarray;
            $response = wp_remote_post( $url, $arguments );
        } else {
            $response = wp_remote_get( $url, $arguments );
        }

        $this->last_status = (int) wp_remote_retrieve_response_code( $response );

        if ( is_wp_error( $response ) || empty( wp_remote_retrieve_body( $response ) ) ) {
            $obj = new \stdClass();
            $obj->status = false;
            $obj->type = "curl_error";
            if ( is_wp_error( $response ) ) {
                $obj->error_msg = $response->get_error_message();
                $obj->curl_errno = $response->get_error_code();
            } else {
                $obj->error_msg = __( 'Empty response from the Envato API.', 'license-envato' );
                $obj->curl_errno = wp_remote_retrieve_response_code( $response );
            }
            return json_encode( $obj );
        } else {
            return wp_remote_retrieve_body( $response );
        }
    }

    /**
     * license_envato_get_option()
     * 
     * @param mixed $key
     * @return mixed
     */
    public function license_envato_get_option( $key ) {
        $option_key = hash( 'crc32b', 'license_envato_envato' ) . $key;
        return get_option( $option_key, null );
    }

    /**
     * get_envato_token()
     * Returns the decrypted Envato API token.
     *
     * @return string
     */
    public function get_envato_token() {
        $encrypted = $this->license_envato_get_option( '_token' );
        if ( empty( $encrypted ) ) {
            return '';
        }
        return license_envato_decrypt_option( $encrypted );
    }

    /**
     * deactive_envato_token()
     * 
     * @return null
     */
    public function deactive_envato_token() {
        if ( !isset( $_POST['unlink_envato_token'] ) ) {
            return;
        }

        // Unslash and sanitize nonce
        $nonce = isset($_POST['_wpnonce']) ? sanitize_text_field(wp_unslash($_POST['_wpnonce'])) : '';
        if ( !wp_verify_nonce( $nonce, 'license_envato_unlink' ) ) {
            wp_die( esc_html__( 'Security check failed. Please try again.', 'license-envato' ) );
        }

        if ( !current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have permission to perform this action.', 'license-envato' ) );
        }

        update_option( 'license_envato_token_valid', false );
        $option_key = hash( 'crc32b', 'license_envato_envato' ) . "_token";
        update_option( $option_key, '' );
    }

    /**
     * envatolicense_verify()
     * Serializes activations per purchase code so concurrent requests can't
     * each pass the "not activated yet" / activation-limit checks and create
     * extra rows or slots (the check-then-write below is not atomic on its own).
     * Covers add-on overrides too, since they run inside verify_license().
     *
     * @param $args
     * @return mixed
     */
    public function envatolicense_verify( $args ) {
        $purchaseCode = isset( $args['code'] ) ? (string) $args['code'] : '';

        $lock = $this->acquire_activation_lock( $purchaseCode );
        if ( false === $lock ) {
            return new WP_Error( 'activation_busy', __( "Another activation for this purchase code is in progress. Please try again.", 'license-envato' ), ["status" => 409] );
        }

        try {
            return $this->verify_license( $args );
        } finally {
            $this->release_activation_lock( $lock );
        }
    }

    /**
     * Take a MySQL named lock for one purchase code.
     *
     * @param string $purchaseCode
     * @return string|false lock name ('' when no lock was needed or the DB
     *                      doesn't support named locks), false on timeout
     */
    private function acquire_activation_lock( $purchaseCode ) {
        if ( '' === $purchaseCode ) {
            return '';
        }

        global $wpdb;
        // Lowercased: lookups run on a case-insensitive collation, so codes
        // differing only in case hit the same row and must share the lock.
        $name = 'le_activate_' . md5( strtolower( $purchaseCode ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock, not a data query.
        $got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, 15 ) );

        if ( null === $got ) {
            // GET_LOCK unsupported (e.g. SQLite drop-in) — proceed unlocked
            return '';
        }

        return '1' === (string) $got ? $name : false;
    }

    /**
     * @param string $lock lock name from acquire_activation_lock()
     * @return void
     */
    private function release_activation_lock( $lock ) {
        if ( '' === $lock || false === $lock ) {
            return;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- named lock, not a data query.
        $wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
    }

    /**
     * verify_license()
     *
     * @param $args
     * @return mixed
     */
    private function verify_license( $args ) {
        $purchaseCode = isset( $args['code'] ) ? $args['code'] : '';
        $requestDomain = isset( $args['domain'] ) ? $args['domain'] : '';
        $requestItemid = isset( $args['itemid'] ) ? $args['itemid'] : '';

        if ( empty( $purchaseCode ) || empty( $requestDomain ) || empty($requestItemid) ) {
            return new WP_Error( 'parameter_request', __( "Sent an invalid request, such as lacking required request parameter.", 'license-envato' ), ["status" => 400] );
        }

        if ( !preg_match( "/^[a-zA-Z0-9\-]+$/", $purchaseCode ) ) {
            return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
        }

        /**
         * Allow add-ons to take over license verification.
         * Return a non-null value (token array or WP_Error) to short-circuit;
         * runs after the basic request validation above.
         */
        $override = apply_filters( 'license_envato_activate_override', null, $args, $this );
        if ( null !== $override ) {
            return $override;
        }

        $get_license = $this->get_licence_verify_into_db( 'purchasecode', $purchaseCode );

        if ( !empty( $get_license ) ) {
            if ( $get_license[0]->token && !empty( $get_license[0]->domain ) ) {
                if ( $get_license[0]->domain == $requestDomain ) {
                    if ($get_license[0]->itemid == $requestItemid) {
                        $token['token'] = $get_license[0]->token;
                        return $token;
                    }else {
                        return new WP_Error( 'invalid_code', __( "Invalid purchase code for this item.", 'license-envato' ), ["status" => 406] );
                    }
                } else {
                    return new WP_Error( 'already_activated', __( "Already activate another domain.", 'license-envato' ), ["status" => 406] );
                }
            } else {
                if ( $get_license[0]->itemid != $requestItemid ) {
                    return new WP_Error( 'invalid_code', __( "Invalid purchase code for this item.", 'license-envato' ), ["status" => 406] );
                }
                $username = $get_license[0]->username;
                $genarateNewToken = $this->genarateNewToken( $purchaseCode, $username, $requestDomain );
                if ( $genarateNewToken ) {
                    do_action( 'license_envato_license_activated', $purchaseCode, $requestDomain, $genarateNewToken );
                    $token['token'] = $genarateNewToken;
                    return $token;
                }
                return new WP_Error( 'activation_failed', __( "Could not activate the license. Please try again.", 'license-envato' ), ["status" => 500] );
            }
        } else {
            // The Envato connection is only required to verify codes we have
            // never seen — licenses already in the database (including manually
            // issued ones) must keep activating even without a connected token.
            if ( get_option( 'license_envato_token_valid' ) == false ) {
                return new WP_Error( 'envato_connection_error', __( "Envato Auth Error, Contact your theme or plugin author.", 'license-envato' ), ["status" => 401] );
            }

            $bad_code_key = 'license_envato_bad_' . md5( $purchaseCode );
            if ( get_transient( $bad_code_key ) ) {
                return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
            }

            $data = $this->getPurchaseKeyDetails( $purchaseCode );

            if ( !empty( $data ) ) {
                $data = json_decode( $data );

                if ( !empty( $data->type ) && $data->type == "curl_error" ) {
                    return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
                } elseif ( !empty( $data->message ) && $data->message == "Unauthorized" ) {
                    return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
                } else {
                    $skip_properties = array( "description", "classification_url", "author_username", "classification", "site", "author_url", "author_image", "summary", "rating_count", "trending", "attributes", "tags", "previews" );
                    if ( !empty( $data->item ) ) {
                        foreach ( $skip_properties as $vl ) {
                            if ( $vl == "previews" ) {
                                if ( !empty( $data->item->$vl->icon_with_landscape_preview->icon_url ) ) {
                                    $data->item->product_icon = $data->item->$vl->icon_with_landscape_preview->icon_url;
                                }
                            }
                            if ( isset( $data->item->$vl ) ) {
                                unset( $data->item->$vl );
                            }
                        }
                    }
                    if ( !empty( $data->buyer ) ) {
                        // The sale must be for the item being activated — otherwise a code
                        // bought for one (cheaper) item would activate any other item.
                        if ( empty( $data->item->id ) || (string) $data->item->id !== (string) $requestItemid ) {
                            return new WP_Error( 'invalid_code', __( "Invalid purchase code for this item.", 'license-envato' ), ["status" => 406] );
                        }

                        /**
                         * Last check on a sale Envato has confirmed, before it is stored
                         * and activated. Return a WP_Error to refuse the activation.
                         *
                         * @param null|WP_Error $error Null accepts the sale.
                         * @param object        $data  The sale, as returned by the Envato API.
                         * @param mixed         $args  The activation request.
                         */
                        $sale_error = apply_filters( 'license_envato_verify_sale', null, $data, $args );
                        if ( is_wp_error( $sale_error ) ) {
                            return $sale_error;
                        }

                        $save_data_db = $this->savedataIntoDB( $data, $purchaseCode, $requestDomain );
                        if ( $save_data_db ) {
                            do_action( 'license_envato_license_activated', $purchaseCode, $requestDomain, $save_data_db );
                            $token['token'] = $save_data_db;
                            return $token;
                        }
                        return new WP_Error( 'activation_failed', __( "Could not save the license activation. Please try again.", 'license-envato' ), ["status" => 500] );
                    }
                    // Envato responded but no sale matches this code — cache the miss so repeated
                    // attempts don't burn the Envato API quota. Only a definite answer counts:
                    // a 429 or 5xx says nothing about the code and must not lock out a real buyer.
                    if ( in_array( $this->last_status, array( 400, 404 ), true ) ) {
                        set_transient( $bad_code_key, 1, 10 * MINUTE_IN_SECONDS );
                    }
                    return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
                }
            } else {
                return new WP_Error( 'invalid_code', __( "Invalid purchase code.", 'license-envato' ), ["status" => 404] );
            }
        }
    }

    /**
     * getPurchaseKeyDetails()
     * 
     * @param $purchase_code
     * @return mixed
     */
    private function getPurchaseKeyDetails( $purchase_code ) {
        $url = "https://api.envato.com/v3/market/author/sale?code=" . rawurlencode( $purchase_code );
        $data = $this->apicall( $url );
        return $data;
    }

    /**
     * get_licence_verify_into_db()
     * 
     * @param mixed $key
     * @param mixed $value
     * @return array|object|null
     */
    public function get_licence_verify_into_db( $key, $value ) {
        global $wpdb;

        $allowed_keys = array('purchasecode', 'token', 'username', 'itemid', 'domain');
        if ( !in_array( $key, $allowed_keys, true ) ) {
            return null; 
        }

        // Never cached: activation limits are decided on this result. A cached row
        // survives for a purchase code sent in another letter case (the database
        // ignores case, a cache key doesn't) and lets that code activate again.

        // Column name can't be a %s placeholder (prepare() would quote it as a string
        // literal), so each allowed column gets its own fully literal query below.
        // prepare() is called inline inside get_results() — going through an
        // intermediate $sql variable stops the checker from recognizing the query
        // as prepared, even though the value is identical.
        switch ( $key ) {
            case 'token':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `itemid`, `token`, `username`, `domain`, `purchasecode`, `licensetype`, `supported_until` FROM {$wpdb->prefix}license_envato_userlist WHERE `token` = %s",
                    $value
                ) );
                break;
            case 'username':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `itemid`, `token`, `username`, `domain`, `purchasecode`, `licensetype`, `supported_until` FROM {$wpdb->prefix}license_envato_userlist WHERE `username` = %s",
                    $value
                ) );
                break;
            case 'itemid':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `itemid`, `token`, `username`, `domain`, `purchasecode`, `licensetype`, `supported_until` FROM {$wpdb->prefix}license_envato_userlist WHERE `itemid` = %s",
                    $value
                ) );
                break;
            case 'domain':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `itemid`, `token`, `username`, `domain`, `purchasecode`, `licensetype`, `supported_until` FROM {$wpdb->prefix}license_envato_userlist WHERE `domain` = %s",
                    $value
                ) );
                break;
            case 'purchasecode':
            default:
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $result = $wpdb->get_results( $wpdb->prepare(
                    "SELECT `itemid`, `token`, `username`, `domain`, `purchasecode`, `licensetype`, `supported_until` FROM {$wpdb->prefix}license_envato_userlist WHERE `purchasecode` = %s",
                    $value
                ) );
                break;
        }
        return $result;
    }

    /**
     * savedataIntoDB()
     * 
     * @param $data
     * @param $purchaseCode
     * @param $domain
     * @return mixed
     */
    private function savedataIntoDB( $data, $purchaseCode, $domain ) {
        $licenseType = $data->license;
        $sold_at = $data->sold_at;
        $support_amount = $data->support_amount;
        $supported_until = $data->supported_until;
        $itemid = $data->item->id;
        $itemname = isset( $data->item->name ) ? $data->item->name : '';
        $username = $data->buyer;
        $token = bin2hex( random_bytes( 32 ) );

        global $wpdb;
        $table_name = $wpdb->prefix . "license_envato_userlist";

        // Use wpdb->insert instead of direct query — no core API exists for custom tables.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table_name,
            array(
                'username' => $username,
                'itemid' => $itemid,
                'itemname' => $itemname,
                'purchasecode' => $purchaseCode,
                'token' => $token,
                'domain' => $domain,
                'licensetype' => $licenseType,
                'sold_at' => $sold_at,
                'support_amount' => $support_amount,
                'supported_until' => $supported_until
            ),
            array('%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s')
        );

        $id = $wpdb->insert_id;
        if ( $id ) {
            wp_cache_set( 'last_changed', microtime(), 'license_envato' );
            return $token;
        }
        return false;
    }

    /**
     * genarateNewToken()
     * 
     * @param $purchaseCode
     * @param $username
     * @param $requestDomain
     * @return mixed
     */
    public function genarateNewToken( $purchaseCode, $username, $requestDomain ) {
        $token = bin2hex( random_bytes( 32 ) );

        global $wpdb;
        
        // Use wpdb->update instead of direct query — no core API exists for custom tables.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $updated = $wpdb->update(
            $wpdb->prefix . 'license_envato_userlist',
            array(
                'token' => $token,
                'domain' => $requestDomain
            ),
            array(
                'purchasecode' => $purchaseCode
            ),
            array('%s', '%s'),
            array('%s')
        );

        if ( $updated ) {
            wp_cache_set( 'last_changed', microtime(), 'license_envato' );
            return $token;
        }
        return false;
    }

    /**
     * envatolicense_deactive()
     * 
     * @param $args
     * @return mixed
     */
    public function envatolicense_deactive( $args ) {
        $token = isset( $args['token'] ) ? $args['token'] : '';

        if ( empty( $token ) ) {
            return new WP_Error( 'deactivated_error', __( "Sent an invalid request, such as lacking required request parameter.", 'license-envato' ), ["status" => 400] );
        }

        if ( !preg_match( "/^[a-zA-Z0-9\-]+$/", $token ) ) {
            return new WP_Error( 'deactivated_error', __( "Invalid purchase code.", 'license-envato' ), ["status" => 400] );
        }

        /**
         * Allow add-ons to take over license deactivation.
         * Return a non-null value (response array or WP_Error) to short-circuit.
         */
        $override = apply_filters( 'license_envato_deactive_override', null, $args, $this );
        if ( null !== $override ) {
            return $override;
        }

        $get_license = $this->get_licence_verify_into_db( 'token', $token );

        if ( !empty( $get_license ) ) {
            if ( $get_license[0]->domain ) {
                global $wpdb;
                
                // Use wpdb->update instead of direct query — no core API exists for custom tables.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $updated = $wpdb->update(
                    $wpdb->prefix . 'license_envato_userlist',
                    array('domain' => ''),
                    array('token' => $token),
                    array('%s'),
                    array('%s')
                );

                if ( $updated ) {
                    wp_cache_set( 'last_changed', microtime(), 'license_envato' );
                    /**
                     * Fires after a license domain is deactivated.
                     *
                     * @param string $token  The deactivated activation token.
                     * @param string $code   The purchase code.
                     * @param string $domain The domain that was deactivated.
                     */
                    do_action( 'license_envato_license_deactivated', $token, isset( $get_license[0]->purchasecode ) ? $get_license[0]->purchasecode : '', $get_license[0]->domain );
                    $deactive['deactive'] = 'Deactivated successfully.';
                    return $deactive;
                }
                return new WP_Error( 'already_deactivated', __( "Already deactivate this license.", 'license-envato' ), ["status" => 406] );
            } else {
                return new WP_Error( 'already_deactivated', __( "Already deactivate this license.", 'license-envato' ), ["status" => 406] );
            }
        } else {
            return new WP_Error( 'deactivated_error', __( "This token is not valid.", 'license-envato' ), ["status" => 406] );
        }
    }
}