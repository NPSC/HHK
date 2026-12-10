window.housekeeping = {};

window.housekeeping.getDtBtns = function(title){
    return [
        {
            extend: "print",
            className: "ui-corner-all",
            autoPrint: true,
            paperSize: "letter",
            exportOptions: {
                columns: ":not(.noPrint)",
                orthogonal:"print",
            },
            title: function(){
                return title;
            },
            messageBottom: function(){
                var now = moment().format("MMM D, YYYY") + " at " + moment().format("h:mm a");
                return '<div style="padding-top: 10px; position: fixed; bottom: 0; right: 0">Printed on '+now+'</div>';
            },
            customize: function (win) {
                $(win.document.body).css("font-size", "0.9em");
                $(win.document.body).find("td .hhk-noprint").hide();

                $(win.document.body).find("table").css("font-size", "inherit");
            }
        }
    ];
}

$(document).ready(function () {
    "use strict";

    var dateFormat = 'ddd MMM D, YYYY';
    var groupingTitle = $('#groupingTitle').val();
    
    housekeeping.cgCols = [
        {	'data': 'Group_Title',
            'title': groupingTitle,
            "visible": false
        },
        {
            'data': 'Room',
            'title': 'Room',
            'searchable': true
        },
        {
            'data': 'Status',
            'title': 'Status',
            'searchable': false,
            'orderable': true,
            'createdCell': function(td, cellData, rowData, col){
                if(rowData.StatusColor){
                    $(td).css("background-color", rowData.StatusColor);
                }
            }

        },
        {
            'data': 'Action',
            'title': 'Action',
            'searchable': false,
            'orderable': false,
            className: "noPrint"
        },
        {
            'data': 'Occupant',
            'title': 'Occupant',
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'numGuests',
            'title': 'Guests',
            'searchable': false,
            'orderable': true
        },
        {
            'data': 'Checked_In',
            'title': 'Checked In',
            'type': 'date',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Expected_Checkout',
            'title': 'Expected Checkout',
            'type': 'date',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Next_Expected_Arrival',
            'title': 'Next Expected Arrival',
            'type': 'date',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Last_Cleaned',
            'title': 'Last Cleaned',
            'type': 'date',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Last_Deep_Clean',
            'title': 'Last Deep Clean',
            'type': 'date',
            render: function (data, type, row) {
                if(type == 'print'){
                    return $(data).val();
                }else{
                    return data;
                }
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Notes',
            'title': 'Latest Note',
            'searchable': true,
            'orderable': false,
            render: function(data, type, row){
                if(type == 'print'){
                    data = $(data);
                    data.find(".hhk-noprint").remove();
                    return data[0].outerHTML;
                }else{
                    return data;
                }
            }
        }
    ];

    housekeeping.inCols = [
        {
            'data': 'Primary Guest',
            'title': window.labels.primaryGuest,
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Guests',
            'title': window.labels.visitor + 's',
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Arrival Date',
            'title': 'Expected Arrival',
            'type': 'date',
            render: function (data, type) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Expected Departure',
            'title': 'Expected Departure',
            'type': 'date',
            render: function (data, type) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Room',
            'title': 'Room',
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Nights',
            'title': 'Nights',
            'searchable': true,
            'orderable': false
        }
    ];

    housekeeping.outCols = [
        {
            'data': 'Room',
            'title': 'Room',
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Visit Status',
            'title': 'Status',
            'searchable': false,
            'orderable': true
        },
        {
            'data': 'Primary Guest',
            'title': 'Occupant',
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Arrival Date',
            'title': 'Checked In',
            'type': 'date',
            render: function (data, type) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Expected Checkout',
            'title': 'Expected Checkout',
            'type': 'date',
            render: function (data, type) {
                return dateRender(data, type, dateFormat);
            },
            'searchable': true,
            'orderable': true
        },
        {
            'data': 'Notes',
            'title': 'Latest Note',
            'searchable': true,
            'orderable': false
        }
    ];

    housekeeping.dtLogColDefs = [
        {
            'targets': [0],
            'data': 'Room',
            'title': 'Room',
            'searchable': true,
            'orderable': true
        },
        {
            'targets': [1],
            'data': 'Type',
            'visible': false
        },
        {
            'targets': [2],
            'data': 'Status',
            'title': 'Status',
            'searchable': false,
            'orderable': true
        },
        {
            "targets": [3],
            'data': 'Last Cleaned',
            'title': 'Last Cleaned',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            }
        },
        {
            "targets": [4],
            'data': 'Last Deep Clean',
            'title': 'Last Deep Clean',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            }
        },
        {
            'targets': [5],
            'data': 'Notes',
            'title': 'Latest Note',
            'searchable': true,
            'orderable': false
        },
        {
            'targets': [6],
            'data': 'User',
            'title': 'User',
            'orderable': true,
            'searchable': true
        },
        {
            "targets": [7],
            'data': 'Timestamp',
            'title': 'Timestamp',
            render: function (data, type, row) {
                return dateRender(data, type, dateFormat);
            }
        }
    ];

    var listEvtTable;
    var coDate = new Date();

    $.extend($.fn.dataTable.defaults, {
        "pageLength": 50,
        "lengthMenu": [[25, 50, -1], [25, 50, "All"]]
    });

    $('#btnReset1, #btnSubmitClean, #btnReset2, #btnPrintAll, #btnExcelAll, #btnSubmitTable, #prtCkOut, #prtCkIn, #prtClnToday').button();

    $("#roomDetailsDialog").dialog({
        width: getDialogWidth(1000),
        autoOpen: false,
        modal: true,
        close: function(){
            $("#roomDetailsDialog").empty();
            try{
                //refresh all tables with notes
                $("table#dirtyTable, table#outTable, table#roomTable").DataTable().ajax.reload();
            }catch(e){

            }
        }
    });

    $("#mainTabs").on("click", ".roomDetails", function(e){
        
        let $this = $(this);
        $("#roomDetailsDialog").empty();
        $("#roomDetailsDialog").append('<div class="roomNotes hhk-tdbox"></div>');

        $("#roomDetailsDialog").find(".roomNotes").notesViewer({
            linkId: $this.data("idroom"),
            linkType: 'room',
            newNoteAttrs: {id:'taNewRNote', name:'taNewRNote'},
            alertMessage: function(text, type) {
                flagAlertMessage(text, type);
            }
        });

        $("#roomDetailsDialog").dialog("option", "title", $this.data("title"));
        $("#roomDetailsDialog").dialog("open");
    });

    window.housekeeping.setRoomStatus = function(idResc, status, srcTbl, cleanDate){
        let params = {
            cmd: "saveRmCleanCode",
            idr: idResc,
            stat: status
        };

        if (cleanDate) {
            params.cleanDate = cleanDate;
        }

        let stopLoading = function(){
            srcTbl.find("td.hhk-loading").removeClass("hhk-loading");
        };

        try{
            fetch('ws_resc.php',{
                method: "POST",
                headers: {
                    "Content-Type": "application/x-www-form-urlencoded",
                    "Accept": "application/json"
                },
                body: new URLSearchParams(params)
            })
            .then((resp)=>{
                if(resp.ok){
                    return resp.json()
                }else{
                    throw new Error(resp.status);
                }
                
            })
            .then((data) => {
                if(data.status == "success"){
                    srcTbl.DataTable().ajax.reload();
                }else if(data.status == "error"){
                    stopLoading();
                    flagAlertMessage(data.msg, 'error');
                }else if(data.gotopage){
                    window.open(data.gotopage, '_self');
                }else if(data.error){
                    stopLoading();
                    flagAlertMessage(data.error, 'error');
                }

            })
            .catch((reason)=>{
                stopLoading();
                flagAlertMessage(reason, "error");
            })

        }catch(e){

        }
    };

    window.housekeeping.closeCleanDatePopover = function(){
        $("#cleanDateInput").datepicker("destroy");
        $("#cleanDatePopover").remove();
        $(document).off(".cleanDatePopover");
    };

    // Set Clean asks which day the room was cleaned (default today), for cleans recorded late.
    window.housekeeping.openCleanDatePopover = function($btn){
        housekeeping.closeCleanDatePopover();

        let $pop = $('<div id="cleanDatePopover" class="ui-widget ui-widget-content ui-corner-all" role="dialog" aria-label="Date cleaned"></div>')
            .css({position: "absolute", zIndex: 1000, padding: "0.75em", boxShadow: "0 2px 8px rgba(0,0,0,0.3)"});
        let $date = $('<input type="text" id="cleanDateInput" autocomplete="off">').css("margin-left", "0.5em");
        let $confirm = $('<button type="button" class="ui-button ui-corner-all">' + $btn.text() + '</button>');
        let $cancel = $('<button type="button" class="ui-button ui-corner-all">Cancel</button>');

        // Earliest day the room could have been cleaned, and why ('guests left' or 'last cleaned'), from the server.
        let minDate = $btn.data("mindate") ? moment($btn.data("mindate"), "YYYY-MM-DD") : null;
        let minText = minDate ? minDate.format("MMM D, YYYY") + ($btn.data("minreason") ? " (" + $btn.data("minreason") + ")" : "") : "";

        $pop.append(
            $('<label for="cleanDateInput">Date cleaned</label>'),
            $date,
            (minDate ? $('<div class="mt-1" style="font-size: 0.9em;"></div>').text("Earliest: " + minText) : null),
            $('<div class="mt-2" style="text-align: right;"></div>').append($cancel, $confirm)
        );
        $("body").append($pop);

        let offset = $btn.offset();
        $pop.css({top: offset.top + $btn.outerHeight() + 4, left: offset.left});

        $date.datepicker({
            yearRange: startYear + ':+00',
            changeMonth: true,
            changeYear: true,
            autoSize: true,
            numberOfMonths: 1,
            minDate: minDate ? minDate.toDate() : null,
            maxDate: 0,
            dateFormat: 'M d, yy'
        }).datepicker("setDate", new Date());

        $confirm.on("click", function(){
            let picked = $date.datepicker("getDate");
            if (!picked || moment(picked).isAfter(moment(), "day")) {
                flagAlertMessage("Choose a date on or before today.", "error");
                return;
            }
            if (minDate && moment(picked).isBefore(minDate, "day")) {
                flagAlertMessage("Choose a date on or after " + minText + ".", "error");
                return;
            }
            let cleanDate = moment(picked).format("YYYY-MM-DD");
            housekeeping.closeCleanDatePopover();
            $btn.parents("td").addClass("hhk-loading");
            housekeeping.setRoomStatus($btn.data("idroom"), $btn.data("setstatus"), $btn.parents("table"), cleanDate);
        });

        $cancel.on("click", housekeeping.closeCleanDatePopover);

        $date.on("keydown", function(e){
            if (e.key === "Enter") {
                e.preventDefault();
                $confirm.trigger("click");
            }
        });

        // Escape in the date field only closes its calendar; clicks in the calendar (appended to body) stay open.
        $(document).on("keydown.cleanDatePopover", function(e){
            if (e.key === "Escape" && e.target !== $date[0]) {
                housekeeping.closeCleanDatePopover();
            }
        }).on("mousedown.cleanDatePopover", function(e){
            if ($(e.target).closest("#cleanDatePopover, #ui-datepicker-div, .ui-datepicker-header").length === 0) {
                housekeeping.closeCleanDatePopover();
            }
        });

        $confirm.trigger("focus");
    };

    $(document).on('click', ".setRoomStat", function(e){
        let $btn = $(e.currentTarget);

        if ($btn.data("askdate")) {
            housekeeping.openCleanDatePopover($btn);
            return;
        }

        $btn.parents("td").addClass("hhk-loading");
        housekeeping.setRoomStatus($btn.data("idroom"), $btn.data('setstatus'), $btn.parents("table"));
    });

    $('#mainTabs').tabs({
        beforeActivate: function (event, ui) {
            if (ui.newPanel.length > 0) {
                if (ui.newTab.prop('id') === 'lishoCL' && !listEvtTable) {

                    listEvtTable = $('#dataTbl').DataTable({
                        "processing": true,
                        "serverSide": true,
                        "ajax": {
                            "url": "ws_resc.php?cmd=clnlog",
                            "type": "POST"
                        },
                        "columnDefs": housekeeping.dtLogColDefs,
                        "deferRender": true,
                        "order": [[7, 'desc']],
                        "pageLength": 50,
                        "lengthMenu": [25, 50, 100],
                        "layout": { topStart: ['buttons', 'info'] },
                        "buttons": housekeeping.getDtBtns("Housekeeping - Cleaning Log"),
                    });
                }else if(ui.newPanel.find("table#roomTable.dataTable").length > 0 || ui.newPanel.find("table#dirtyTable.dataTable").length > 0){
                    ui.newPanel.find("table").DataTable().ajax.reload();
                }
            }
        }
    });
    $('#mainTabs').tabs("option", "active", window.curTab);

    $('#ckInDate').datepicker({
        yearRange: '-1:+01',
        changeMonth: true,
        changeYear: true,
        autoSize: true,
        numberOfMonths: 1,
        dateFormat: 'M d, yy',
        onClose: function (dateText) {
            var d = new Date(dateText);
            if (d != coDate) {
                coDate = d;
                $('#inTable').DataTable().ajax.url('ws_resc.php?cmd=cleanStat&tbl=inTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", coDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", coDate));
                var updatedBtn = housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking In - " + $.datepicker.formatDate("M d, yy", coDate))[0];
                $('#inTable').DataTable().button(0).remove().add(0, updatedBtn);
                $('#inTable').DataTable().ajax.reload();
            }
        }
    });

    $('#ckInDate').datepicker('setDate', coDate);

    $('#inButtonSet.week-button-group').on('click', 'button', function (e) {
        var btn = $(this)
        $('.week-button-group button').removeClass("ui-state-active");
        if (btn.data("weeks")) {
            var startDate = new Date();
            var endDate = new Date();
            endDate.setDate(startDate.getDate() + (btn.data("weeks") * 7));

            $('#inTable').DataTable().ajax.url('ws_resc.php?cmd=cleanStat&tbl=inTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", startDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", endDate));
            var updatedBtn = housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking In - " + $.datepicker.formatDate("M d, yy", startDate) + " to " + $.datepicker.formatDate("M d, yy", endDate))[0];
            $('#inTable').DataTable().button(0).remove().add(0, updatedBtn);
            $('#inTable').DataTable().ajax.reload();
            btn.addClass("ui-state-active");
        }
    });

    $('#ckoutDate').datepicker({
        yearRange: '-1:+01',
        changeMonth: true,
        changeYear: true,
        autoSize: true,
        numberOfMonths: 1,
        dateFormat: 'M d, yy',
        onClose: function (dateText) {
            var d = new Date(dateText);
            if (d != coDate) {
                coDate = d;
                $('#outTable').DataTable().ajax.url('ws_resc.php?cmd=cleanStat&tbl=outTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", coDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", coDate));
                var updatedBtn = housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking Out - " + $.datepicker.formatDate("M d, yy", coDate))[0];
                $('#outTable').DataTable().button(0).remove().add(0, updatedBtn);
                $('#outTable').DataTable().ajax.reload();
            }
        }
    });

    $('#ckoutDate').datepicker('setDate', coDate);

    $('#outButtonSet.week-button-group').on('click', 'button', function (e) {
        var btn = $(this)
        $('.week-button-group button').removeClass("ui-state-active");
        if (btn.data("weeks")) {
            var startDate = new Date();
            var endDate = new Date();
            endDate.setDate(startDate.getDate() + (btn.data("weeks") * 7));

            $('#outTable').DataTable().ajax.url('ws_resc.php?cmd=cleanStat&tbl=outTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", startDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", endDate));
            var updatedBtn = housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking Out - " + $.datepicker.formatDate("M d, yy", startDate) + " to " + $.datepicker.formatDate("M d, yy", endDate))[0];
            $('#outTable').DataTable().button(0).remove().add(0, updatedBtn);
            $('#outTable').DataTable().ajax.reload();
            btn.addClass("ui-state-active");
        }
    });


    $('#roomTable').dataTable({
        ajax: {
            url: 'ws_resc.php?cmd=cleanStat&tbl=roomTable',
            dataSrc: 'roomTable'
        },
        "deferRender": true,
        "columns": housekeeping.cgCols,
        rowGroup: {dataSrc: 'Group_Title'},
        "layout": { topStart: ['buttons', 'info'] },
        "buttons": housekeeping.getDtBtns("Housekeeping - All Rooms"),
        "drawCallback": function(settings, json){
            $('.ckdate').datepicker({
                yearRange: startYear + ':+01',
                changeMonth: true,
                changeYear: true,
                autoSize: true,
                numberOfMonths: 1,
                maxDate: 0,
                dateFormat: 'M d, yy'
            });
        }
    });

    $('#dirtyTable').dataTable({
        'responsive':true,
        ajax: {
            url: 'ws_resc.php?cmd=cleanStat&tbl=dirtyTable',
            dataSrc: 'dirtyTable'
        },
        "deferRender": true,
        "columns": housekeeping.cgCols,
        rowGroup: {dataSrc: 'Group_Title'},
        "layout": { topStart: ['buttons', 'info'] },
        "buttons": housekeeping.getDtBtns("Housekeeping - Rooms Not Ready"),
        "drawCallback": function(settings, json){
            $('.ckdate').datepicker({
                yearRange: startYear + ':+01',
                changeMonth: true,
                changeYear: true,
                autoSize: true,
                numberOfMonths: 1,
                maxDate: 0,
                dateFormat: 'M d, yy'
            });
        }
    });

    var outTbl = $('#outTable').DataTable({
        ajax: {
            url: 'ws_resc.php?cmd=cleanStat&tbl=outTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", coDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", coDate),
            dataSrc: 'outTable'
        },
        "deferRender": true,
        "columns": housekeeping.outCols,
        "layout": { topStart: ['buttons', 'info'] },
        "buttons": housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking Out - " + $.datepicker.formatDate("M d, yy", coDate)),
    });
    outTbl.buttons().container().appendTo("#ckout .tbl-btns");

    var inTbl = $('#inTable').DataTable({
        ajax: {
            url: 'ws_resc.php?cmd=cleanStat&tbl=inTable&stdte=' + $.datepicker.formatDate("yy-mm-dd", coDate) + '&enddte=' + $.datepicker.formatDate("yy-mm-dd", coDate),
            dataSrc: 'inTable'
        },
        "deferRender": true,
        "columns": housekeeping.inCols,
        "layout": { topStart: ['buttons', 'info'] },
        "buttons": housekeeping.getDtBtns("Housekeeping - " + labels.visitor + "s Checking In - " + $.datepicker.formatDate("M d, yy", coDate)),
    });

    inTbl.buttons().container().appendTo("#ckin .tbl-btns");

    $('#atblgetter').dataTable({
        'responsive':true,
        'columnDefs': [
            {'targets': [3, 4],
                'type': 'date',
                'render': function (data, type) {
                    return dateRender(data, type, dateFormat);
                }
            }
        ],
    });

    $('#outButtonSet').controlgroup();
    $('#inButtonSet').controlgroup();

    $('div#mainTabs').show();
});