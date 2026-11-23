/**
 *
 * @param {string}
 *            mess
 * @param {boolean}
 *            wasError
 * @param {jQuery}
 *            $txtCtrl
 * @returns {undefined}
 */
function flagAlertMessage(mess, wasError, $txtCtrl, title = '') {
	// Types: alert, success, warning, error, info/information
	var type = 'info';

	if (!mess || mess == '') {
		return;
	}

	if (typeof wasError === 'boolean') {
		type = (wasError ? 'error' : 'success');
	} else if (typeof wasError === 'string') {
		type = wasError;
	}

	try {

		if(type == 'error'){
			toastr.error(mess, title);
		}else if(type == 'success'){
			toastr.success(mess, title);
		}else if(type == 'warning'){
			toastr.warning(mess, title);
		}else{
			toastr.info(mess, title);
		}

	} catch (err) {
		// do nothing for now.
	}

	// Show message in a given container.
	if ($txtCtrl === undefined || $txtCtrl === null) {
		return;
	}

	$txtCtrl.html(mess).show();
}
function dateRender(data, type, format) {
	// If display or filter data is requested, format the date
	if (type === 'display' || type === 'filter' || type === 'print') {

		if (data === undefined || data === null || data === '') {
			return '';
		}

		data = data.trim();

		if (data === null || data === '') {
			return '';
		}

		if (moment(data, 'YYYY-MM-DD HH:mm:ss.SSSS Z').isValid()===false) {
			return data;
		}

		if (!format || format === '') {
			format = 'MMM D, YYYY';
		}

		return moment(data, 'YYYY-MM-DD HH:mm:ss.SSSS Z').format(format);
	}

	// Otherwise the data type requested (`type`) is type detection or
	// sorting data, for which we want to use the integer, so just return
	// that, unaltered
	return data;
}

function dayRender(data, type, format) {
	// If display or filter data is requested, format the date
	if (type === 'display' || type === 'filter' || type === 'print') {

		if (data === undefined || data === null || data === '') {
			return '';
		}

		data = data.trim();

		if (data === null || data === '') {
			return '';
		}

		if (moment(data, 'MM-DD').isValid()===false) {
			return data;
		}

		if (!format || format === '') {
			format = 'MMM D';
		}

		return moment(data, 'MM-DD').format(format);
	}

	// Otherwise the data type requested (`type`) is type detection or
	// sorting data, for which we want to use the integer, so just return
	// that, unaltered
	return data;
}

function isIE() {
	var ua = window.navigator.userAgent;
	return /MSIE|Trident/.test(ua);
}

/**
 * A page in a modal dialog, framed. The dialog is removed when it closes.
 *
 * @param {string} src     page to show
 * @param {number} width   dialog width, narrowed to fit the window (getDialogWidth)
 * @param {number} height  dialog height
 * @param {string} title
 * @param {object} buttons jQuery UI dialog buttons
 * @returns {jQuery} the dialog
 */
function openiframe(src, width, height, title, buttons) {
	// styled inline: pag.js is on admin pages too, which don't load house.css
	var $dialog = $('<div class="hhk-iframe-dialog" style="position: relative; overflow: hidden; padding: 0;">'
			+ '<div class="hhk-loading-spinner" style="position: absolute; top: 0; right: 0; bottom: 0; left: 0; padding-top: 100px; text-align: center;">'
			+ '<img src="../images/ui-anim_basic_16x16.gif" alt=""><p>Loading...</p></div>'
			+ '<iframe style="display: block; border: 0; width: 100%; height: 100%;"></iframe></div>');

	$dialog.find("iframe").on("load", function() {
		$dialog.find(".hhk-loading-spinner").hide();
	}).attr("src", src);

	$("body").append($dialog);

	$dialog.dialog({
		width : getDialogWidth(width),
		height : height,
		modal : true,
		title : title,
		buttons : buttons,
		close : function(event, ui) {
			$dialog.dialog("destroy").remove();
		}
	});

	return $dialog;
}

/**
 * An invoice (ShowInvoice.php) in a dialog, with a button to open it in its own tab instead.
 *
 * @param {string} invoiceNumber
 * @param {string} [title] dialog title, "Invoice <number>" when not given
 * @param {string} [url]   the invoice page, when it's not the house-relative ShowInvoice.php
 */
function showInvoice(invoiceNumber, title, url) {
	url = url || ('ShowInvoice.php?invnum=' + encodeURIComponent(invoiceNumber));

	// ShowInvoice.php's .invPage is max-width 800px; plus the framed page's margins and a scrollbar
	openiframe(url, 860, Math.round($(window).height() * 0.9), title || ('Invoice ' + invoiceNumber), {
		"Open in New Tab" : function() {
			window.open(url, "_blank");
		},
		"Close" : function() {
			$(this).dialog("close");
		}
	});
}

// Invoice links anywhere (reports, notes, the payment chooser) open in the invoice dialog. A ctrl/shift/cmd or
// middle click still opens a tab, and the PDF download link is left alone.
$(document).on("click", 'a[href*="ShowInvoice.php"]', function(event) {
	if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey || event.button !== 0 || !$.ui || !$.ui.dialog) {
		return;
	}

	var url = new URL(this.href, window.location.href);
	var invoiceNumber = url.searchParams.get("invnum");

	if (!invoiceNumber || url.searchParams.has("pdfDownload") || url.searchParams.has("createlink")) {
		return;
	}

	event.preventDefault();
	showInvoice(invoiceNumber, null, url.href);
});

function logoutTimer(){
	var timerID;
	var intervalID;
	var expiresIn;

	function resetTimer(){
		$.ajax({
			url: '../admin/ws_session.php',
			dataType: 'json',
			success: function(data){
				clearTimeout(timerID);
				clearInterval(intervalID);
				if(data.ExpiresIn > 60){
					timerID = setTimeout(resetTimer, (data.ExpiresIn-60)*1000);
					$dialog.dialog('close');
				}else{
					$("#expiresIn").text(data.ExpiresIn);
					expiresIn = data.ExpiresIn;
					intervalID = setInterval(countdown, 1000);
					$dialog.dialog('open');
					timerID = setTimeout(function(){location.reload();}, (data.ExpiresIn+1)*1000);
				}
			}
		});
	}

	function countdown(){
		if(expiresIn > 0){
			expiresIn--;
			$("#expiresIn").text(expiresIn);
		}
	}

	$dialog = $('<div id="logoutTimer" style="display:none; text-align: center;"><h3>You will be logged out in</h3><h2><span id="expiresIn"></span> Seconds</h2></div>');
	$('#contentDiv').append($dialog);

	$dialog.dialog({
		width : getDialogWidth(400),
		height : 230,
		modal : true,
		autoOpen: false,
		title : "Stay Logged In?",
		closeOnEscape: false,
		buttons : {
			"Stay Logged In" : function(){
				$.ajax({
					url: '../admin/ws_session.php?cmd=extend',
					dataType: 'json',
					success: function(data){
						clearTimeout(timerID);
						clearInterval(intervalID);
						if(data.ExpiresIn > 60){
							timerID = setTimeout(resetTimer, (data.ExpiresIn-60)*1000);
							$dialog.dialog('close');
						}
					}
				});
			}
		}
	});

	resetTimer();
}

/* set dialog width based on screen size */
function getDialogWidth(defaultWidth){
	var winWidth = $(window).width();
	var dialogWidth = defaultWidth;

	if(typeof defaultWidth == "number" && winWidth < defaultWidth - 30){
		dialogWidth = winWidth - 30;
	}
	return dialogWidth;
}

function hhkReportError(message, infoArray){
	$.ajax({
		url: "../house/ws_admin.php",
		dataType: 'JSON',
		type: 'post',
		data: {
			cmd: 'reportError',
			message: message,
			info: infoArray
		},
		success: function( data ){
			
		}
	});
}

$(document).ready(
	function() {
		"use strict";
		// Hover states on the nav bar left icons.
		$("ul.hhk-ui-icons li").hover(function() {
			$(this).addClass("ui-state-hover");
		}, function() {
			$(this).removeClass("ui-state-hover");
		});

		//hover on bootstrap nav dropdowns
		$('.navbar-nav .dropdown').hover(function(){
			var $toggle = $(this).find(".dropdown-toggle"), hadFocus = $toggle.is(':focus');
			$toggle.dropdown('show');
			// Bootstrap's show() focuses the toggle, so opening on hover left Chrome's focus ring on it; a hover
			// shouldn't move focus (keyboard focus, already there, is left alone)
			if (!hadFocus) {
				$toggle.trigger('blur');
			}
		}, function(){
			$(this).find(".dropdown-toggle").dropdown('hide');
		});

		//$('#contentDiv').css('margin-top',
		//		$('#global-nav').css('height'));

		if ($('#dchgPw').length > 0) {
			var chPwButtons = {
				"Save" : function() {

					// SSO users have no password to change
					if ($('#utxtOldPw').length === 0) {
						$(this).dialog("close");
						return;
					}

					var oldpw = $('#utxtOldPw'), pw1 = $('#utxtNewPw1'), pw2 = $('#utxtNewPw2'), msg = $('#pwChangeErrMsg'),
						fieldMsgs = {old: $('#oldPwErrMsg'), newer: $('#newPwErrMsg'), confirm: $('#confirmPwErrMsg')},
						fieldInputs = {old: oldpw, newer: pw1, confirm: pw2};

					$('div#chgPassword').find("input").prop("type", "password");
					$('div#chgPassword').find("button.showPw").attr("title", "Show password")
						.find("i").removeClass("bi-eye-slash-fill").addClass("bi-eye-fill");
					msg.empty();
					$.each(fieldMsgs, function(field, $el) {
						$el.empty();
						fieldInputs[field].removeClass("ui-state-error");
					});

					if (oldpw.val() == "" && (pw1.val() != "" || pw2.val() != "")) {
						oldpw.addClass("ui-state-error");
						fieldMsgs.old.text("Current Password is required");
						return;
					}

					// if intent is to change password
					if (oldpw.val() != "") {

						// the server checks that the passwords match and meet the rules, and says which field is wrong
						var postData = $('#chgPasswordForm').serialize() + '&cmd=chgpw';
						oldpw.val('');
						pw1.val('');
						pw2.val('');

						$.post("../house/ws_admin.php", postData, function(data) {
							if (data) {
								try {
									data = $.parseJSON(data);
								} catch (err) {
									alert("Parser error - "
											+ err.message);
									return;
								}
								if (data.error) {

									if (data.gotopage) {
										window.open(data.gotopage,
												'_self');
									}
									flagAlertMessage(data.error, 'error');

								} else if (data.success) {

									flagAlertMessage(data.success,
											'success');
									$("#dchgPw").dialog('close');

								} else if (data.warning) {
									if (data.fieldErrors && Object.keys(data.fieldErrors).length > 0) {
										$.each(data.fieldErrors, function(field, msgs) {
											if (fieldInputs[field]) {
												fieldInputs[field].addClass("ui-state-error");
												fieldMsgs[field].html(msgs.join("<br>"));
											}
										});
									} else {
										msg.html(data.warning);
									}
								}
							}
						});
					}
					//$("#dchgPw").dialog('close');
				}
			}
						//two factor Auth
						$('div#dchgPw #mfaTabs').tabs();
						$('div#dchgPw button, div#dchgPw input[type=submit]').button();


						$('div#dchgPw #mfaEmail tbody tbody').addClass('hhk-flex');

						//delete saved evices
						$('div#dchgPw').on('click', 'button#clearDevices', function(){
							$.post("../house/ws_admin.php", {
								cmd : 'clear2faTokens'
							}, function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										flagAlertMessage("Saved devices cleared successfully", "success");
										$('div#dchgPw #savedDevices').hide();
									}
								}
							});
						});

						//generate new Authenticator secret and QR code
						$('div#dchgPw').on('click', '#mfaAuthenticator button#genTOTPSecret', function(){
							$.post("../house/ws_admin.php", {
								cmd : 'gen2fa',
								method : 'authenticator'
							}, function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										$('#mfaAuthenticator input[name=secret]').val(data.secret);
										$('div#qrcode').html('<img src="'+ data.url + '">').show();
										$('#mfaAuthenticator .otpForm').show();
										$('#mfaAuthenticator #showqrhelp').hide();
										$('button#genTOTPSecret').hide();
									}
								}
							});
						});

						//show existing Authenticator QR code
						$('div#dchgPw').on('click', '#mfaAuthenticator button#getTOTPSecret', function(){
							$.post("../house/ws_admin.php", {
								cmd : 'get2fa'
							}, function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										$('div#qrcode').html('<img src="'+ data.url + '">');
										$('#mfaAuthenticator .otpForm').hide();
										$('#mfaAuthenticator #showqrhelp').show();
									}
								}
							});
						});

						$('div#dchgPw').on('click', 'button#genEmailSecret', function(){
							var $target = $(this);
							var method = 'email';
							var inputdata = $('#userSettingsEmail').serialize();
							inputdata += "&method=email&cmd=gen2fa";
							$.post("../house/ws_admin.php", inputdata, function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										$target.parents('.mfaContent').find('button').button();
										$target.parents('.mfaContent').find('.otpForm input[name=secret]').val(data.secret);
										$target.parents('.mfaContent').find('.otpForm').show();
										$target.hide();
									}
								}
							});
						});

						$('div#dchgPw').on('click', 'button.disableMFA', function(){
							var $target = $(this);

							$.post("../house/ws_admin.php", {
								cmd : 'disable2fa',
								method : $(this).data("method")
							}, function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										flagAlertMessage("Two step verification method disabled.",'success');
										$target.parents('.mfaContent').html(data.mkup).find('button, input[type=submit]').button();
										$('div#dchgPw #mfaEmail tbody tbody').addClass('hhk-flex');
									}
								}
							});
						});


						//submit + verify OTP
						$('div#dchgPw').on('submit', '.otpForm', function(e){
							e.preventDefault();
							var $this = $(this);

							$.post("../house/ws_admin.php", $(this).serialize(),
								function(data) {
								if (data) {
									try {
										data = $.parseJSON(data);
									} catch (err) {
										alert("Parser error - "
												+ err.message);
										return;
									}
									if (data.error) {
										flagAlertMessage(data.error,'error');
									} else if (data.success) {
										$(".otpForm").hide();
										$("#qrcode").empty().hide();
										if(data.backupCodes){
											$("p#backupCodes").html("<br>" + data.backupCodes.join("<br><br>"));
											$("div#backupCodeDiv").show();
										}
										flagAlertMessage("Two Step Verification enabled successfully", 'success');
										if($this.find("input[name=method]").val() == "email"){
											$("#dchgPw").dialog('close');
										}
									}
								}
							});
						});

			//Enter in the password form does the same as the Save button
			$('div#dchgPw').on('submit', '#chgPasswordForm', function(e){
				e.preventDefault();
				chPwButtons["Save"].call($('#dchgPw')[0]);
			});

			$('.hhk-tooltip').tooltip({
				classes : {
					"ui-tooltip" : "ui-corner-all"
				}
			});

			$('#userSettingsBtn').button().click(
					function() {
						chPwButtons["Cancel"] = function() {
							$(this).dialog("close");
						};
						$(".PassExpDesc").hide();
						$('div#dchgPw #chgPassword').find('input').removeClass("ui-state-error").val('');
						$('div#dchgPw #chgPassword').find('.fieldErrMsg').empty();
						$('#pwChangeErrMsg').text('');

						$('div#dchgPw').find('button, input[type=submit]').button();
						$('div#dchgPw').find("#qrcode").empty();
						$('div#dchgPw').find("#otpForm").hide();
						$('#dchgPw').dialog("option", "title", "User Settings");
						$('#dchgPw').dialog("option", "closeOnEscape", true);
						$('#dchgPw').dialog("option", "dialogClass", '');
						$('#dchgPw').dialog("option", "buttons", chPwButtons);
						$('#dchgPw').dialog('open');
						$('#txtOldPw').focus();
					});

			$(document).on('click', '.showPw', function(e) {
				var input = $(this).parent().find("input");
				var icon = $(this).find("i");
				if(input.prop("type") == "password"){
					input.prop("type", "text");
					icon.removeClass("bi-eye-fill").addClass("bi-eye-slash-fill");
					$(this).attr("title", "Hide password");
				}else{
					input.prop("type", "password");
					icon.removeClass("bi-eye-slash-fill").addClass("bi-eye-fill");
					$(this).attr("title", "Show password");
				}
			});

			var chgPW = $("input#showUserSettings").val();
			if (chgPW) {
				var autoOpen = true;
			} else {
				var autoOpen = false;
				chPwButtons["Cancel"] = function() {
					$(this).dialog("close");
				};
				$(".PassExpDesc").hide();
			}

			$('div#dchgPw').find('button').button();

			$('div#dchgPw').on('change', 'input', function() {
				$(this).removeClass("ui-state-error");
				$(".hhk-alert").hide();
				$('#pwChangeErrMsg').text('');
				$(this).closest('.col-7').find('.fieldErrMsg').empty();
			});


			$('#dchgPw').dialog({
				autoOpen : autoOpen,
				width : getDialogWidth(1000),
				autoResize : true,
				resizable : true,
				modal : true,
				title : "Welcome",
				buttons : chPwButtons
			});
		}

		//Logout after inactivity
		logoutTimer();

		//autosize textarea based on content
		$(document).on("input", "textarea.hhk-autosize", function () {
            this.style.height = 'auto';
            this.style.height = (this.scrollHeight + 3) + 'px';
		});
		$(document).find("textarea.hhk-autosize").trigger("input");
});

/**
 * Restrict text inputs to numbers.  Non-numeric characters are stripped as the user types,
 * and the value is formatted once the user leaves the field.
 *
 * @param {jQuery} $inputs
 * @param {function} formatter value formatter run on blur; defaults to 2 decimal places (money)
 * @returns {undefined}
 */
function setupNumericInputs($inputs, formatter) {
    "use strict";

    if (typeof formatter !== 'function') {
        formatter = function (val) {
            var amt = parseFloat(val);
            return isNaN(amt) ? '' : amt.toFixed(2);
        };
    }

    // Strip non-numeric, non-decimal characters as the user types.
    $inputs.on('input', function () {
        var val = this.value;
        var stripped = val.replace(/[^0-9.]/g, '');

        if (stripped !== val) {
            var pos = Math.max(0, this.selectionStart - (val.length - stripped.length));
            this.value = stripped;
            this.setSelectionRange(pos, pos);
        }
    });

    // Format once the user leaves the field.
    $inputs.on('blur', function () {
        this.value = formatter(this.value);
    });
}

/**
 * Check-in buttons: make sure no other visit is still in the reservation's room
 * before going to the check-in page.  Shows the reason if the room is occupied.
 *
 * @param {number} rid  Reservation Id
 * @param {string} url  Check-in page to open when the room is free
 */
function checkinIfRoomFree(rid, url) {

    $.post('ws_resv.php', {cmd: 'ckinRoomFree', rid: rid}, function (data) {

        try {
            data = $.parseJSON(data);
        } catch (err) {
            flagAlertMessage(err.message, 'error');
            return;
        }

        if (data.error) {
            flagAlertMessage(data.error, 'error');
            return;
        }

        if (data.occupied) {
            flagAlertMessage(data.occupied, 'error');
            return;
        }

        window.open(url, '_self');
    });
}
