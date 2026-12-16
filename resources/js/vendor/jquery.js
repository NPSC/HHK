// Sets window.$/jQuery in its own module so it runs before the jQuery
// plugins that resources/js/vendor.js imports after it.
import $ from "jquery";

window.$ = window.jQuery = $;

export default $;
