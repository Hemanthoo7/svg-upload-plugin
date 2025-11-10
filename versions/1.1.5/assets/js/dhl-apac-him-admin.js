(function($) {
    // Debug mode flag (set via WordPress enqueue or inline script)
    window.DHL_APAC_DEBUG = window.DHL_APAC_DEBUG || false;

    $(document).ready(function() {
        $(document).on('click', '.button.dhl_him_create_lable', function() {
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Create Label button clicked, triggering form submission');
            }
            $('#him_dhl_order_lable_form_data_save').prop('checked', true);
            $('#poststuff #woocommerce-order-actions .inside .save_order').trigger('click');
        });

        $('input[name^="dhl_soldto_account"]').on('keypress', function(e) {
            var keyCode = e.which || e.keyCode;
            if (!(keyCode >= 48 && keyCode <= 57)) {
                $('.error').css('display', 'inline');
                if (window.DHL_APAC_DEBUG) {
                    console.warn('DHL_APAC: Non-numeric input detected in sold-to account field', $(this).val());
                }
                return false;
            } else {
                $('.error').css('display', 'none');
            }
        });

        function restrictToNumericWithDecimal(selector) {
            $(selector).on('keypress', function(e) {
                var keyCode = e.which || e.keyCode;
                if (!(keyCode >= 48 && keyCode <= 57) && keyCode !== 46 && keyCode !== 8) {
                    if (window.DHL_APAC_DEBUG) {
                        console.warn('DHL_APAC: Invalid character entered in numeric field', selector, String.fromCharCode(keyCode));
                    }
                    return false;
                }
                if (keyCode === 46 && $(this).val().indexOf('.') !== -1) {
                    if (window.DHL_APAC_DEBUG) {
                        console.warn('DHL_APAC: Multiple decimal points prevented in field', selector);
                    }
                    return false;
                }
            });
        }
        restrictToNumericWithDecimal('input[name^="him_dhl_shipping_cash_on_delivery"]');
        restrictToNumericWithDecimal('input.form-control.dhl-him-cash-on-del');
        restrictToNumericWithDecimal('input[name^="him_dhl_shipping_shipment_value_protection"]');
        restrictToNumericWithDecimal('input.form-control.dhl-him-shipment-insurance');

        $('input[name^="him_dhl_shipment_weight"]').on('keypress', function(e) {
            var keyCode = e.which || e.keyCode;
            if (!(keyCode >= 48 && keyCode <= 57) && keyCode !== 8) {
                if (window.DHL_APAC_DEBUG) {
                    console.warn('DHL_APAC: Non-numeric input prevented in shipment weight field', String.fromCharCode(keyCode));
                }
                return false;
            }
        });

        $('input[name^="dhl_client_id"]').on('input', function() {
            $('input[name^="hiddencliendid"]').val($(this).val());
        });
        $('input[name^="dhl_client_secret_passworrd"]').on('input', function() {
            $('input[name^="hiddencliendsecretid"]').val($(this).val());
        });

        $(document).on('click', 'button.button.testconnectioncheck', function() {
            var clientId = $('input[name="hiddencliendid"]').val();
            var clientSecret = $('input[name="hiddencliendsecretid"]').val();
            if (!clientId || !clientSecret) {
                if (window.DHL_APAC_DEBUG) {
                    console.error('DHL_APAC: Missing client ID or secret for test connection');
                }
                return;
            }
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Initiating test connection check with client ID', clientId);
            }
            him_check_dhl_auth_client_api(clientId, clientSecret);
        });

        function him_check_dhl_auth_client_api(clientId, clientSecret) {
            $.ajax({
                url: himVars.admin_url,
                type: 'POST',
                dataType: 'json',
                data: {
                    dhl_client_id: clientId,
                    dhl_secret_client_id: clientSecret,
                    action: 'him_check_dhl_auth_client_api'
                },
                beforeSend: function() {
                    $('.loading-icon').show();
                },
                success: function(response) {
                    if (response.status) {
                        $('input[name="hiddencliendid"]').val(response.dhl_client_id);
                        $('input[name="hiddencliendsecretid"]').val(response.dhl_secret_client_id);
                        if (window.DHL_APAC_DEBUG) {
                            console.log('DHL_APAC: AJAX test connection successful', response);
                        }
                    }
                    $(response.him_auth_response).insertBefore('.him-test-connection-message');
                    $('.test-connection-check .successfull, .test-connection-check .unsuccessfull')
                        .addClass('him-ajax-successfull');
                },
                error: function(xhr, status, error) {
                    if (window.DHL_APAC_DEBUG) {
                        console.error('DHL_APAC: AJAX test connection failed', {
                            status: status,
                            error: error,
                            response: xhr.responseText
                        });
                    }
                },
                complete: function() {
                    $('.loading-icon').hide();
                    $('.him-ajax-successfull').fadeOut(5000);
                }
            });
        }

        function toggleHandoverFields() {
            var handoverVal = $('#him_dhl_shipping_handover_method option:selected').val();
            var returnMode = $('#him_dhl_shipping_address_return_mode option:eq(1)').val();
            var fields = [
                'him_dhl_shipping_pickup_date',
                'him_dhl_shipping_companyName',
                'him_dhl_shipping_buyer_name',
                'him_dhl_shipping_address_line_one',
                'him_dhl_shipping_address_line_two',
                'him_dhl_shipping_address_line_three',
                'him_dhl_shipping_address_city',
                'him_dhl_shipping_address_state',
                'him_dhl_shipping_address_district',
                'him_dhl_shipping_address_country',
                'him_dhl_shipping_address_postcode',
                'him_dhl_shipping_address_phone',
                'him_dhl_shipping_address_email'
            ];

            if (handoverVal === '2') {
                fields.forEach(function(field) {
                    $('input[name="' + field + '"]').attr('readonly', false);
                });
                if (returnMode === '02') {
                    $('#him_dhl_shipping_address_return_mode option:eq(1)').attr('disabled', false);
                }
                $('#him_dhl_shipping_address_country').removeClass('add-disable-css');
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Handover method set to 2, enabling fields');
                }
            } else {
                fields.forEach(function(field) {
                    $('input[name="' + field + '"]').attr('readonly', true);
                    if (field === 'him_dhl_shipping_pickup_date') {
                        $('input[name="' + field + '"]').val('');
                    }
                });
                if (returnMode === '02') {
                    $('#him_dhl_shipping_address_return_mode option:eq(1)').attr('disabled', true);
                }
                $('#him_dhl_shipping_address_country').addClass('add-disable-css');
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Handover method not 2, disabling fields');
                }
            }
        }
        $('#him_dhl_shipping_handover_method').on('change', toggleHandoverFields);
        $(window).on('load', toggleHandoverFields);

        $(window).on('load', function() {
            if ($('p').hasClass('him_dhl_lable_error_message')) {
                $('html, body').animate({
                    scrollTop: $('.him_dhl_lable_error_message').offset().top
                }, 2000);
                setTimeout(function() {
                    $('#him-woocommerce-create-dhl-label').css('top', '150px');
                }, 2500);
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Scrolling to error message on page load');
                }
            }
        });

        $(window).on('scroll', function() {
            $('#him-woocommerce-create-dhl-label').css('top', '0');
        });

        function toggleReturnForm() {
            var returnMode = $('#him_dhl_shipping_address_return_mode option:selected').val();
            $('.h-row.him-dhl-return-form').css('display', returnMode === '03' ? 'block' : 'none');
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Return mode changed to', returnMode);
            }
        }
        $('#him_dhl_shipping_address_return_mode').on('change', toggleReturnForm);
        $(window).on('load', toggleReturnForm);

        $(document).on('click', '.him-dhl-cashon-delievry', function() {
            $('#him_dhl_shipping_cash_on_delivery').toggleClass('show-cash-field');
            $('.dhl-him-cash-on-del').toggleClass('dhl-him-cash-on-true')
                .prop('disabled', !$('.dhl-him-cash-on-del').hasClass('dhl-him-cash-on-true'));
            if (!$('.dhl-him-cash-on-del').hasClass('dhl-him-cash-on-true')) {
                $('.dhl-him-cash-on-del, #him_dhl_shipping_cash_on_delivery').val('');
            }
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Toggled cash on delivery field', $('.dhl-him-cash-on-del').hasClass('dhl-him-cash-on-true'));
            }
        });

        $(document).on('click', '.him-dhl-shipment-protection', function() {
            $('#him_dhl_shipping_shipment_value_protection').toggleClass('show-cash-field');
            $('.dhl-him-shipment-insurance').toggleClass('dhl-him-shipment-insurance-true')
                .prop('disabled', !$('.dhl-him-shipment-insurance').hasClass('dhl-him-shipment-insurance-true'));
            if (!$('.dhl-him-shipment-insurance').hasClass('dhl-him-shipment-insurance-true')) {
                $('.dhl-him-shipment-insurance, #him_dhl_shipping_shipment_value_protection').val('');
            }
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Toggled shipment protection field', $('.dhl-him-shipment-insurance').hasClass('dhl-him-shipment-insurance-true'));
            }
        });

        $('.dhl-him-cash-on-del').on('input', function() {
            var sum = 0;
            $('.dhl-him-cash-on-del').each(function() {
                var val = parseFloat($(this).val()) || 0;
                sum += val;
            });
            $('#him_dhl_shipping_cash_on_delivery').val(sum.toFixed(2));
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Updated cash on delivery sum', sum.toFixed(2));
            }
        });

        $('.dhl-him-shipment-weight').on('input', function() {
            var sum = 0;
            $('.dhl-him-shipment-weight').each(function() {
                var val = parseInt($(this).val()) || 0;
                sum += val;
            });
            $('#him_dhl_shipping_weight').val(sum);
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Updated shipment weight sum', sum);
            }
        });

        $('.dhl-him-shipment-insurance').on('input', function() {
            var sum = 0;
            $('.dhl-him-shipment-insurance').each(function() {
                var val = parseFloat($(this).val()) || 0;
                sum += val;
            });
            $('#him_dhl_shipping_shipment_value_protection').val(sum.toFixed(2));
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Updated shipment insurance sum', sum.toFixed(2));
            }
        });

        $(window).on('load', function() {
            if ($('#him_dhl_shipping_cash_on_delivery').val()) {
                $('.him-dhl-cashon-delievry').trigger('click');
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Auto-triggered cash on delivery toggle on load');
                }
            }
            if ($('#him_dhl_shipping_shipment_value_protection').val()) {
                $('.him-dhl-shipment-protection').trigger('click');
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Auto-triggered shipment protection toggle on load');
                }
            }
        });

        function toggleMultiPieces() {
            var isChecked = $('#him_dhl_shipping_multi_pieces_shipment').is(':checked');
            $('.him-dhl-delivery-option, .him-dhl-repeated-multi-shipment')
                .css('display', isChecked ? 'block' : 'none');
            if (isChecked) {
                if (!$('input[name="him_dhl_shipping_multi_pieces_complete_del"]:checked').length) {
                    $('#him-dhl-completed-del').prop('checked', true);
                    if (window.DHL_APAC_DEBUG) {
                        console.log('DHL_APAC: Set default to complete delivery for multi-piece shipment');
                    }
                }
            }
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Toggled multi-piece shipment', isChecked);
            }
        }

        // $('#him_dhl_shipping_multi_pieces').on('click', toggleMultiPieces);
        $('#him_dhl_shipping_multi_pieces_shipment').on('click', toggleMultiPieces);
        $(window).on('load', toggleMultiPieces);

        $('.dhl-him-edit-lable-btn').on('click', function() {
            window.location.href = window.location.href + '&editlable=true';
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Edit label button clicked');
            }
        });

        $('.dhl-him-delete-lable-btn').on('click', function() {
            window.location.href = window.location.href + '&deletel=true';
            $('#him_dhl_order_lable_form_data_save').prop('checked', false);
            $('#poststuff #woocommerce-order-actions .inside .save_order').trigger('click');
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Delete label button clicked');
            }
        });

        // Add Row functionality
        $('#him-dhl-add-row').on('click', function() {
            var row = $('.empty-row.dhl-him-custom-repeter-text').clone(true);
            row.removeClass('empty-row dhl-him-custom-repeter-text').css('display', 'table-row');
            row.insertBefore('#dhl-him-repeatable-fieldset-one tbody>tr:last');
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Added new row to repeatable fieldset');
            }
            return false;
        });

        // Remove Row functionality
        $('.dhl-him-remove-row').on('click', function() {
            $(this).parents('tr').remove();
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Removed row from repeatable fieldset');
            }
            return false;
        });

        function validateShipmentWeight() {
            var weight = parseInt($('input[name="him_dhl_shipping_weight"]').val()) || 0;
            if (weight === 0) {
                $('.dhl_him_create_lable').prop('disabled', true);
                if (window.DHL_APAC_DEBUG) {
                    console.warn('DHL_APAC: Shipment weight is zero, disabling create label button');
                }
            } else {
                $('.dhl_him_create_lable').prop('disabled', false);
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Valid shipment weight, enabling create label button', weight);
                }
            }
        }
        
        $(window).on('load', validateShipmentWeight);
        
        $('input[name^="him_dhl_shipping_weight"]').on('input', function() {
            var inputVal = $(this).val();
            var isValid = $.isNumeric(inputVal) && parseInt(inputVal) > 0;
            $('.dhl_him_create_lable').prop('disabled', !isValid);
            if (window.DHL_APAC_DEBUG) {
                console.log('DHL_APAC: Shipment weight input changed', {
                    value: inputVal,
                    valid: isValid
                });
            }
        });

        $('#him_dhl_order_pickup_account').on('change', function() {
            var picID = $(this).val();
            if (picID) {
                var currentUrl = window.location.href;
                var url = new URL(currentUrl);
                if (url.searchParams.has('pickup')) {
                    url.searchParams.delete('pickup');
                }
                url.searchParams.append('pickup', picID);
                window.location.href = url.toString();
                if (window.DHL_APAC_DEBUG) {
                    console.log('DHL_APAC: Pickup account changed, redirecting with pickup ID', picID);
                }
            }
        });
    });
})(jQuery);