// Third-party libraries, built by Vite into one classic script
// (public/build/assets/vendor-[hash].js) that pages load through VENDOR_JS.
//
// It is an IIFE, not an ES module, so it runs in place like the separate
// <script src> files it replaces and sets the same globals ($, DataTable,
// FullCalendar, ...) before the pages' own scripts run. Imports run in
// order: jQuery first, then everything that attaches to window.jQuery.

// jQuery
import "./vendor/jquery.js";

// Bootstrap 5 JS (with Popper). See giveJqueryUiButtonAndTooltip() below.
import * as bootstrap from "bootstrap";
window.bootstrap = bootstrap;

// jQuery UI and widgets that attach to window.jQuery
import "jquery-ui/dist/jquery-ui.js";
// Pre-3.0.0 build from GitHub (not on npm); the local multiselect CSS matches it.
import "./vendor/jquery.multiselect.min.js";
// jSignature signature pads ($.fn.jSignature)
import "jsignature/libs/jSignature.min.js";
// formBuilder/formRender. en-US.lang stays in public/js/formBuilder, where
// the pages point i18n.location.
import "formBuilder/dist/form-builder.min.js";
import "formBuilder/dist/form-render.min.js";

// DataTables 3 with the extensions HHK uses, jQuery UI styling.
// The download-builder bundle this replaces also carried AutoFill,
// ColReorder, ColumnControl, DateTime, FixedColumns, RowReorder and Select;
// none of those are used.
import DataTable from "datatables.net-jqui";
import "datatables.net-jqui/css/dataTables.jqueryui.css";
import "datatables.net-buttons-jqui";
import "datatables.net-buttons-jqui/css/buttons.jqueryui.css";
import "datatables.net-fixedheader-jqui";
import "datatables.net-fixedheader-jqui/css/fixedHeader.jqueryui.css";
import "datatables.net-responsive-jqui";
import "datatables.net-responsive-jqui/css/responsive.jqueryui.css";
import "datatables.net-rowgroup-jqui";
import "datatables.net-rowgroup-jqui/css/rowGroup.jqueryui.css";

// Excel and PDF export buttons
import JSZip from "jszip";
import pdfMake from "pdfmake/build/pdfmake";
import pdfFonts from "pdfmake/build/vfs_fonts";

// FullCalendar with the scheduler (resource timeline) plugins, shaped like
// its official index.global.js build.
import * as FullCalendar from "fullcalendar-scheduler";

import toastr from "toastr";
// HHK's own toastr theme (colors, icons, opacity), not toastr/build/toastr.css
import "../css/toastr.css";

// Bootstrap Icons font (bi bi-* classes)
import "bootstrap-icons/font/bootstrap-icons.min.css";
// Icon name => code point, for the icon autocomplete (bsIconList below)
import bootstrapIcons from "bootstrap-icons/font/bootstrap-icons.json";
import * as he from "he";
import DOMPurify from "dompurify";
import moment from "moment";
// Google libphonenumber (PhoneNumberUtil / PhoneNumberFormat), used by js/addrPrefs.js
import libphonenumber from "google-libphonenumber";
// Node's Buffer; pages call buffer.Buffer.from(...).toString("base64")
import * as buffer from "buffer";
// Uppy file uploader: the document upload and guest photo dialogs (js/uploader.js)
import { Uppy } from "@uppy/core";
import Dashboard from "@uppy/dashboard";
import Webcam from "@uppy/webcam";
import ImageEditor from "@uppy/image-editor";
import Compressor from "@uppy/compressor";
import XHRUpload from "@uppy/xhr-upload";
import "@uppy/core/css/style.min.css";
import "@uppy/dashboard/css/style.min.css";
import "@uppy/webcam/css/style.min.css";
import "@uppy/image-editor/css/style.min.css";
// HHK overrides (z-index above jQuery UI dialogs)
import "../css/uppy.css";

pdfMake.addVirtualFileSystem(pdfFonts);
DataTable.Buttons.jszip(JSZip);
DataTable.Buttons.pdfMake(pdfMake);
// $.fn.dataTable / $.fn.DataTable, as the download-builder bundle did
DataTable.use(window.jQuery);

// Bootstrap puts its jQuery plugins on $.fn at DOMContentLoaded, replacing
// jQuery UI's $.fn.button and $.fn.tooltip, which the pages use. Give those
// back to jQuery UI and keep Bootstrap's as $.fn.bsButton / $.fn.bsTooltip,
// as the hand-modified bootstrap.min.js this replaces did. This listener is
// added after Bootstrap's (that module has already run), so it runs after it.
function giveJqueryUiButtonAndTooltip() {
  const $ = window.jQuery;

  if ($.fn.button?.Constructor === bootstrap.Button) {
    $.fn.bsButton = $.fn.button.noConflict();
  }
  if ($.fn.tooltip?.Constructor === bootstrap.Tooltip) {
    $.fn.bsTooltip = $.fn.tooltip.noConflict();
  }
}

if (document.readyState === "loading") {
  document.addEventListener("DOMContentLoaded", giveJqueryUiButtonAndTooltip);
} else {
  giveJqueryUiButtonAndTooltip();
}

Object.assign(window, {
  DataTable,
  JSZip,
  pdfMake,
  FullCalendar,
  toastr,
  he,
  DOMPurify,
  moment,
  libphonenumber,
  buffer,
  // Uppy.Uppy, Uppy.Dashboard, ..., like Uppy's own CDN bundle
  Uppy: { Uppy, Dashboard, Webcam, ImageEditor, Compressor, XHRUpload },
  // Every Bootstrap icon as a jQuery UI autocomplete source, used by the icon
  // fields in house/js/rescBuilder.js: [{ label: "alarm", value: "bi bi-alarm" }, ...]
  bsIconList: Object.keys(bootstrapIcons)
    .sort()
    .map((name) => ({ label: name, value: `bi bi-${name}` })),
});
