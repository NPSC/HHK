function isNumber(n) {
    "use strict";
    return !isNaN(parseFloat(n)) && isFinite(n);
}

var fixedRate = $('#fixedRate').val();
var savedRow;

function getRoomFees(cat) {
    if (cat != '' && cat != fixedRate) {
        // go get the total
        var ds = parseInt($('#txtNites').val(), 10);
        if (isNaN(ds)) {
            ds = 0;
        }
        var ct = parseInt($('#txtCredit').val(), 10);
        if (isNaN(ct)) {
            ct = 0;
        }
        $('#spnAmount').text('').addClass('ui-autocomplete-loading');
        $.post('ws_ckin.php', {
            cmd: 'rtcalc',
            rcat: cat,
            nites: ds,
            credit: ct
        }, function (data) {
            $('#spnAmount').text('').removeClass('ui-autocomplete-loading');
            data = $.parseJSON(data);
            if (data.error) {
                if (data.gotopage) {
                    window.open(data.gotopage, '_self');
                }
                flagAlertMessage(data.error, true);
                return;
            }
            if (data.amt) {
                $('#spnAmount').text(data.amt);
            }
            if (data.cat) {
                $('#selRateCategory').val(cat);
            }
        });
    }
}
function setupRates() {
    "use strict";
    $('#txtFixedRate').change(function () {
        if ($('#selRateCategory').val() == fixedRate) {
            var amt = parseFloat($(this).val());
            if (isNaN(amt) || amt < 0) {
                amt = parseFloat($(this).prop("defaultValue"));
                if (isNaN(amt) || amt < 0)
                    amt = 0;
                $(this).val(amt);
            }
            var ds = parseInt($('#txtNites').val(), 10);
            if (isNaN(ds)) {
                ds = 0;
            }
            $('#spnAmount').text(amt * ds);
        }
    });
    $('#txtNites, #txtCredit').change(function () {
        getRoomFees($('#selRateCategory').val());
    });
    $('#selRateCategory').change(function () {
        if ($(this).val() == fixedRate) {
            $('.hhk-fxFixed').show();
        } else {
            $('.hhk-fxFixed').hide();
            getRoomFees($(this).val());
        }
        $('#txtFixedRate').change();
    });
    $('#selRateCategory').change();
}
function getResource(idResc, type, trow) {
    "use strict";
    if ($('#cancelbtn').length > 0) {
        $('#cancelbtn').click();
    }
    $.post('ws_resc.php', {
        cmd: 'getResc',
        tp: type,
        id: idResc
    }, function (data) {
        if (data) {
            try {
                data = $.parseJSON(data);
            } catch (err) {
                alert("Parser error - " + err.message);
                return;
            }
            if (data.error) {
                if (data.gotopage) {
                    window.open(data.gotopage, '_self');
                }
                flagAlertMessage(data.error, true);
                return;
            }
            if (data.row) {
                savedRow = trow.children();
                trow.children().remove().end().append($(data.row)).find('.ckdate').datepicker({dateFormat: 'M d, yy'});
                $('#savebtn').button().click(function () {
                    var btn = $(this);
                    saveResource(btn.data('id'), btn.data('type'), btn.data('cls'));
                });
                $('#cancelbtn').button().click(function () {
                    trow.children().remove().end().append(savedRow);
                    $('.reNewBtn').button();
                });
            }
        }
    });
}
function getStatusEvent(idResc, type, title) {
    "use strict";
    $.post('ws_resc.php', {
        cmd: 'getStatEvent',
        tp: type,
        title: title,
        id: idResc
    }, function (data) {
        if (data) {
            try {
                data = $.parseJSON(data);
            } catch (err) {
                alert("Parser error - " + err.message);
                return;
            }
            if (data.error) {
                if (data.gotopage) {
                    window.open(data.gotopage, '_self');
                }
                flagAlertMessage(data.error, true);
                return;
            }
            if (data.tbl) {
                $('#statEvents').children().remove().end().append($(data.tbl));
                $('.ckdate').datepicker({autoSize: true, dateFormat: 'M d, yy'});
                var buttons = {
                    "Save": function () {
                        saveStatusEvent(idResc, type);
                    },
                    'Cancel': function () {
                        $(this).dialog('close');
                    }
                };
                $('#statEvents').dialog('option', 'buttons', buttons);
                $('#statEvents').dialog('open');
            }
        }
    });
}
function saveStatusEvent(idResc, type) {
    "use strict";
    $.post('ws_resc.php', $('#statForm').serialize() + '&cmd=saveStatEvent' + '&id=' + idResc + '&tp=' + type,
            function (data) {
                $('#statEvents').dialog('close');
                if (data) {
                    try {
                        data = $.parseJSON(data);
                    } catch (err) {
                        alert("Parser error - " + err.message);
                        return;
                    }
                    if (data.error) {
                        if (data.gotopage) {
                            window.open(data.gotopage, '_self');
                        }
                        flagAlertMessage(data.error, true);
                        return;
                    }

                    if (data.msg && data.msg != '') {
                        flagAlertMessage(data.msg, false);
                    }

                }
            });
}
function saveResource(idresc, type, clas) {
    "use strict";
    var parms = {};
    $('.' + clas).each(function () {

        if ($(this).attr('type') === 'radio' || $(this).attr('type') === 'checkbox') {
            if (this.checked !== false) {
                parms[$(this).attr('id')] = 'on';
            }
        } else {
            parms[$(this).attr('id')] = $(this).val();
        }
    });
    $.post('ws_resc.php', {
        cmd: 'redit',
        tp: type,
        id: idresc,
        parm: parms
    }, function (data) {
        if (data) {
            try {
                data = $.parseJSON(data);
            } catch (err) {
                alert("Parser error - " + err.message);
                return;
            }
            if (data.error) {
                if (data.gotopage) {
                    window.open(data.gotopage, '_self');
                }
                flagAlertMessage(data.error, true);
                return;
            } else if (data.roomList) {
                $('#roomTable').children().remove().end().append($(data.roomList));
                $('#tblroom').dataTable({
                    "pageLength": 50,
                    "order": [[1, 'asc']],
                    "lengthMenu": [[20, 50, -1], [20, 50, "All"]]
                });
            } else if (data.rescList) {
                $('#rescTable').children().remove().end().append($(data.rescList));
                $('#tblresc').dataTable({
                    "pageLength": 50,
                    "order": [[6, 'asc'], [1, 'asc']],
                    "lengthMenu": [[20, 50, -1], [20, 50, "All"]]
                });
            } else if (data.constList) {
                $('#constr').children().remove().end().append($(data.constList));
            }
            $('.reNewBtn').button();
        }
    });
}

$(document).ready(function () {
    "use strict";

	$('#formBuilder').hhkFormBuilder({
		labels: $.parseJSON($("#labels").val()),
		fieldOptions:$.parseJSON($("#frmOptions").val()),
		demogs: $.parseJSON($('#frmDemog').val()),
        insTypes: $.parseJSON($("#insTypes").val()),
	});

    var tabIndex = parseInt($('#tabIndex').val());
    var tabActive = $('#tabActive').val();
    $('#btnMulti, #btnkfSave, #btnNewK, #btnNewF, #btnAttrSave, #btnhSave, #btnItemSave, #btnTaxSave, .reNewBtn').button();

    $('#txtFaIncome, #txtFaSize').change(function () {
        var inc = $('#txtFaIncome').val().replace(',', ''),
                size = $('#txtFaSize').val(),
                errmsg = $('#spnErrorMsg');
        errmsg.text('');
        $('#txtFaIncome, #txtFaSize, #spnErrorMsg').removeClass('ui-state-highlight');
        if (inc == '' || size == '') {
            $('#spnFaCatTitle').text('');
            $('#hdnRateCat').val('');
            return false;
        }
        if (inc == '' || inc == '0' || isNaN(inc)) {
            $('#txtFaIncome').addClass('ui-state-highlight');
            errmsg.text('Fill in the Household Income').addClass('ui-state-highlight');
            return false;
        }
        if (size == '' || size == '0' || isNaN(size)) {
            $('#txtFaSize').addClass('ui-state-highlight');
            errmsg.text('Fill in the Household Size').addClass('ui-state-highlight');
            return false;
        }
        $.post('ws_ckin.php', {
            cmd: 'rtcalc',
            income: inc,
            hhsize: size,
            nites: 0
        }, function (data) {
            data = $.parseJSON(data);
            if (data.catTitle) {
                $('#spnFaCatTitle').text(data.catTitle);
            }
            if (data.cat) {
                $('#hdnRateCat').val(data.cat);
            }
        });
        return false;
    });
    setupRates();
    $('#mainTabs').tabs();
    //$('#mainTabs').tabs("option", "active", tabIndex);
    if (tabActive.length > 0) {
        let tabIndex = $('#mainTabs ul a[href="' + tabActive + '"]').parent().index();
        $('#mainTabs').tabs("option", "active", tabIndex);
    }
    $('#statEvents').dialog({
        autoOpen: false,
        resizable: true,
        width: getDialogWidth(1000),
        modal: true,
        title: 'Manage Status Events'
    });
    $('#divNewForm').dialog({
        autoOpen: false,
        resizable: true,
        width: getDialogWidth(425),
        modal: true,
        title: 'Create New Form',
        buttons: {
            "Create New Form": function() {
                var fmType = $('#hdnFormType').val(),
                    fmLang = $('txtformLang').val();

                if (fmType !== '' && fmLang !== '') {
                    // Make a new form
                    $('#formFormNew').submit();
                    $(this).dialog("close");
                }
            },
            "Cancel": function() {
                $(this).dialog("close");
                $('#regTabDiv').tabs('option', 'active', 0);
            }
        }
    });

    $('div#mainTabs').on('click', '.reEditBtn, .reNewBtn', function () {
        getResource($(this).attr('name'), $(this).data('enty'), $(this).parents('tr'));
    });
    $('div#mainTabs').on('click', '.reStatBtn', function () {
        getStatusEvent($(this).attr('name'), $(this).data('enty'), $(this).data('title'));
    });
    $('#btnNewForm').button().click(function () {
    	$('#divNewForm').dialog('open');
    });
    $('#selFormUpload').change(function (e, changeEventData) {

        $('#hdnFormType').val('');

        if ($(this).val() == '') {
        	$('#divUploadForm').empty();
        	$('#btnNewForm').hide()
        	return;
        }
        $('#spnFrmLoading').show();

        $.post('ResourceBuilder.php', {'ldfm': $(this).val()},
            function (data) {
                $('#spnFrmLoading').hide();

                if (data) {
                	data = $.parseJSON(data);

                    $('#divUploadForm').empty().append(data.mkup);
                    $('#btnNewForm').show();
                    $('#hdnFormType').val(data.type);
                   	$('#spanFrmTypeTitle').text(data.title);
                   	$('#txtformLang').val('');

                    $('#regTabDiv').tabs({
                        collapsible: true,
                    });

                    $('#regTabDiv .ui-tabs-nav').sortable({
                        axis: "x",
                        items: "> li.hhk-sortable",
                        stop: function(event, ui) {
                          $('#regTabDiv').tabs( "refresh" );

                          var order = $('#regTabDiv .ui-tabs-nav').sortable('toArray', {'attribute': 'data-code'});

						  data = {
								  'cmd':'reorderfm',
								  'formDef':$(document).find('#regTabDiv').data('formdef'),
								  'order':order
								  };

                          $.ajax({
                       		url: 'ResourceBuilder.php',
                        	type: "POST",
                        	data: JSON.stringify(data),
                        	processData: false,
                        	contentType: "application/json; charset=UTF-8",
                        	dataType: 'json',
                        	success: function(data) {
                            	if(data && data.status == "error"){
                            		flagAlertMessage("Unable to set form order: " + data.message, true);
                            	}
                        	}
                          });
                        }
                      });

                    $('#divUploadForm button').button();
                    $('#divUploadForm input[type=submit]').button();
                    if(changeEventData && changeEventData.docCode){
                    	$('#regTabDiv').find('li.ui-tabs-tab[aria-selected=false] #docTab-' + changeEventData.docCode).click();
                    }
                }
            });
    });
    $('#selFormUpload').change();

	$(document).on("click", ".uploadFormDiv form #docDelFm", function(e){
		$(".uploadFormDiv form input[name=docAction]").val("docDelete");
	});

	$(document).on("click", ".uploadFormDiv form #docSaveFm", function(e){
		$(".uploadFormDiv form input[name=docAction]").val("docUpload");
	});

	$(document).on("submit", ".uploadFormDiv form, #formFormNew", function(e) {
	    e.preventDefault();
	    var formData = new FormData(this);

		$.ajax({
	        url: $(this).attr("action"),
	        type: 'POST',
	        data: formData,
	        dataType: "json",
	        success: function (data) {
	        	if(data.success){
	        		flagAlertMessage(data.success, false);
	        	}else if(data.error){
	        		flagAlertMessage(data.error, true);
	        	}
	            if(data.docCode){
	            	$('#selFormUpload').trigger('change', [{"docCode":data.docCode}]);
	            }else{
	            	$('#selFormUpload').change();
	            }
	        },
	        cache: false,
	        contentType: false,
	        processData: false
	    });
	});

    $('#tblresc').dataTable({
        "pageLength": 50,
        "order": [[6, 'asc'], [1, 'asc']],
        "lengthMenu": [[20, 50, -1], [20, 50, "All"]]
    });

    $('#tblroom').dataTable({
        "pageLength": 50,
        "order": [[1, 'asc']],
        "lengthMenu": [[20, 50, -1], [20, 50, "All"]]
    });

    $("#mainTabs").on('change', '.hhk-selLookup', function () {
        let $sel = $(this),
            table = $(this).find("option:selected").text(),
            type = $(this).val();

        if ($sel.data('type') === 'd') {
            table = $sel.val();
            type = 'd';
        }else if($sel.val() == "ReservStatus"){
			table = "ReservStatus";
			type = "ReservStatus";
        }else if ($sel.data('type') === 'insurance'){
        	table = "insurance";
        	type = $sel.val();
        }

        $sel.closest('form').children('div.lookupDetailTbl').empty().text('Loading...');
        $sel.prop('disabled', true);

        $.post('ResourceBuilder.php', {table: table, cmd: "load", tp: type},
                function (data) {
                    $sel.prop('disabled', false);
                    if (data) {
                        $sel.closest('form').children('div.lookupDetailTbl').empty().append(data).find(".sortable tbody")
                        	.sortable({
                        		items: "tr:not(.no-sort)",
                        		handle: ".sort-handle",
                        		update: function (e, ui) {
                        			$(this).find("tr").each(function(i){
                        				$(this).find("td:first input").val(i);
                        			});
                        		}
                            });
                        bsIconAutocomplete($sel.closest('form').children('div.lookupDetailTbl'));
                    } else {
                        $sel.closest('form').children('div.lookupDetailTbl').empty();
                    }
                });
    });

    
    // Additional charge & discount amounts: strip non-numeric characters as the user types.
    $("#mainTabs").on('input', '.hhk-chargeAmt', function () {
        var val = this.value;
        var stripped = (val.charAt(0) === '-' ? '-' : '') + val.replace(/[^0-9.]/g, '');

        if (stripped !== val) {
            var pos = Math.max(0, this.selectionStart - (val.length - stripped.length));
            this.value = stripped;
            this.setSelectionRange(pos, pos);
        }
    });

    // On blur, default to 0. Charges are forced positive and discounts negative, both to 2 decimal places.
    // Rate adjustments can be any positive or negative number and are not rounded.
    $("#mainTabs").on('blur', '.hhk-chargeAmt', function () {
        var amt = parseFloat(this.value),
            sign = $(this).data('sign');

        if (isNaN(amt)) {
            amt = 0;
        }

        if (sign === 'any') {
            this.value = (amt === 0 ? '0' : String(amt));
            return;
        }

        if (sign === 'neg') {
            amt = 0 - Math.abs(amt);
        } else if (sign === 'pos') {
            amt = Math.abs(amt);
        }

        // avoid showing "-0.00"
        if (Math.abs(amt) < 0.005) {
            amt = 0;
        }

        this.value = amt.toFixed(2);
    });

    // Lookup "Replace With" dropdowns are sent hidden and empty.  Show one only while its row's Delete is checked,
    // filling it from the table's template the first time; the whole column shows only while something is checked.
    $("#mainTabs").on('change', 'input.hhkdiagdelcb', function () {
        let $table = $(this).closest('table'),
            $sel = $(this).closest('tr').find('select.hhk-replaceWith');

        if (this.checked && $sel.children('option').length === 0) {
            $sel.html($table.find('select.hhk-replaceWithTemplate').html());
        }

        $sel.toggle(this.checked);
        $table.find('.hhk-replaceWithCol').toggle($table.find('input.hhkdiagdelcb:checked').length > 0);
    });

    $("#mainTabs").on('click', '.hhk-saveLookup', function () {
        let $frm = $(this).closest('form');
        let sel = $frm.find('select.hhk-selLookup');
        let table = sel.find('option:selected').text(),
            type = $frm.find('select').val(),
            $btn = $(this);

        if (sel.data('type') === 'd') {
            table = sel.val();
            type = 'd';
        }

        if ($btn.val() === 'Saving...') {
            return;
        }

        $btn.val('Saving...');

        saveLookups($frm, table, type).then(function (data) {
            if (data) {
                $frm.children('div.lookupDetailTbl').empty().append(data).find(".sortable tbody")
                    .sortable({
                        items: "tr:not(.no-sort)",
                        handle: ".sort-handle",
                        update: function (e, ui) {
                            $(this).find("tr").each(function (i) {
                                $(this).find("td:first input").val(i);
                            });
                        }
                    });
            }
        }).catch(function (err) {
            flagAlertMessage(err.message, true);
        }).finally(function () {
            $btn.val('Save');
        });
    });

    // Delete external pay type
    $('#rateTable').on('click', '.hhk-delExtPayType', function () {
        var $btn = $(this),
            code = $btn.data('code'),
            desc = $btn.data('desc');

        if (!confirm('Remove pay type "' + desc + '"?\n\nIf it has been used on existing payments it will be hidden, otherwise it will be deleted.')) {
            return;
        }

        $btn.prop('disabled', true);

        $.post('ResourceBuilder.php', {cmd: 'delExtPayType', code: code}, function (data) {
            if (data.error) {
                flagAlertMessage(data.error, true);
                $btn.prop('disabled', false);
                return;
            }
            if (data.action === 'deleted') {
                $btn.closest('tr').remove();
            } else if (data.action === 'hidden') {
                $btn.closest('tr').fadeOut(400, function () { $(this).remove(); });
            }
            flagAlertMessage(data.success, false);
        }, 'json').fail(function () {
            flagAlertMessage('Server error removing pay type.', true);
            $btn.prop('disabled', false);
        });
    });

    //sortable demo categories
    $("#formdemo .sortable tbody, #rateTable .sortable tbody")
        .sortable({
            items: "tr:not(.no-sort)",
            handle: ".sort-handle",
            update: function (e, ui) {
                $(this).find("tr").each(function(i){
                    $(this).find("td:first input").val(i);
                });
            }
        });

    // Save Demo categories.
    $('#btndemoSave').click(function () {
        var $frm = $(this).closest('form');
        var $btn = $(this);
        $btn.val('Saving...');

        saveLookups($frm, 'Demographics', 'm').then(function (data) {
            if (data) {
                $frm.children('div.lookupTbl').children().remove().end().append(data).find(".sortable tbody")
                    .sortable({
                        items: "tr:not(.no-sort)",
                        handle: ".sort-handle",
                        update: function (e, ui) {
                            $(this).find("tr").each(function (i) {
                                $(this).find("td:first input").val(i);
                            });
                        }
                    });
            }
        }).catch(function (err) {
            flagAlertMessage(err.message, true);
        }).finally(function () {
            $btn.val('Save');
        });
    }).button();

    // Save PSG checkbox list.
    $("#checklistSection").on('click', '#btncblistSave', function () {
        var $frm = $(this).closest('form');
        var $btn = $(this);
        $btn.val('Saving...');

        saveLookups($frm, 'Checklist', 'm').then(function (data) {
            if (data) {
                $("#checklistSection").empty().append(data).find(".sortable tbody")
                    .sortable({
                        items: "tr:not(.no-sort)",
                        handle: ".sort-handle",
                        update: function (e, ui) {
                            $(this).find("tr").each(function (i) {
                                $(this).find("td:first input").val(i);
                            });
                        }
                    });

                $("#checklistSection").find(".hhk-saveLookup, .hhk-saveccblist").button();
            }
        }).catch(function (err) {
            flagAlertMessage(err.message, true);
        }).finally(function () {
            $btn.val('Save');
        });
    })

    $(document).on("click", "#btnInsSave", function (e) {
        var $frm = $(this).closest('form');

        $.post('ResourceBuilder.php', $frm.serialize(),
            function (data) {
                if (data.success) {
                    flagAlertMessage(data.success, false);
                } else if (data.error) {
                    flagAlertMessage(data.error, true);
                }
                $("#selInsLookup").trigger("change");
            },
            "json");
    });

    $("#mainTabs .hhk-saveLookup, #mainTabs .hhk-saveccblist").button();

    // Add diagnosis and locations
    if ($('#btnAddDiags').length > 0) {
        $('#btnAddDiags').button();
    }
    if ($('#btnAddLocs').length > 0) {
        $('#btnAddLocs').button();
    }
    if ($('#btnHouseDiscs').length > 0) {
        $('#btnHouseDiscs').button();
    }
    if ($('#btnAddnlCharge').length > 0) {
        $('#btnAddnlCharge').button();
    }

    $('input.number-only').change(function () {
        if (isNumber(this.value) === false) {
            $(this).val('0');
        }
        $(this).val(this.value);
    });
    $('#mainTabs').addClass('d-inline-block');

    $(document).on('click', '.replaceForm', function(){
        var form = $(this).closest("div.row").find('.uploadFormDiv');
        if(form.is(':hidden')){
			$(this).text('Cancel');
        }else{
			$(this).text('Replace Form');
			form.find('input[type=file]').val('');
        }
		form.toggle();

    });

});

/**
 * A form's fields as an object, nesting bracketed names the way PHP does:
 * txtDiag[12] => { txtDiag: { 12: "..." } }, and name[] appends.  Disabled
 * fields and unchecked boxes are left out, as in a normal form post.
 */
function formToObject($frm) {
    const out = {};

    $frm.serializeArray().forEach(function ({ name, value }) {
        const keys = name.replace(/\]/g, '').split('[');   // "txtDiag[12]" => ["txtDiag", "12"]
        let node = out;

        keys.forEach(function (key, i) {
            if (key === '') {
                key = node.length;   // name[] appends to an array
            }
            if (i === keys.length - 1) {
                node[key] = value;
            } else {
                node = node[key] ??= (keys[i + 1] === '' ? [] : {});
            }
        });
    });

    return out;
}

/**
 * Saves a lookup form as a JSON request.  As JSON the rows don't count against
 * PHP's max_input_vars, which a long lookup list posted as form fields could
 * exceed (losing the rest).  Resolves with the re-rendered table's HTML.
 */
async function saveLookups($frm, table, tp) {
    const res = await fetch('ResourceBuilder.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ cmd: 'save', table: table, tp: tp, lookups: formToObject($frm) })
    });

    if (!res.ok) {
        throw new Error('Saving failed: server error ' + res.status);
    }

    return res.text();
}

function bsIconAutocomplete(container) {
    container.find("input.bs-icon").each(
        function (i,v) {
            $(v).autocomplete({
                source: bsIconList,
                position: { my: "left top", at: "left bottom", collision: "flip" },
                minLength: 3,
                select: function (event, ui) {
                    if (ui.item) {
                        $(this).val(ui.item.value);
                        $(this).data("icon-value", ui.item.value);
                        $(this).closest("td").find(".demogIconPreview").attr("class", "demogIconPreview mx-2 " + ui.item.value);
                        return false;
                    }
                }
            }).autocomplete("instance")._renderItem = function (ul, item) {
                return $( "<li>" )
                .append( '<div><i style="font-size: 1.1em" class="mr-2 '+ item.value + '"></i>' + item.label + "</div>" )
                .appendTo( ul );
            };
        });
}
