(function ($) {
    'use strict';

    if (!$) {
        return;
    }

    // Chatty only uses Velocity for two effects. This tiny shim keeps the
    // plugin self-contained without adding another remote dependency.
    $.fn.velocity = function (name, options) {
        options = options || {};

        if (name === 'fadeIn') {
            var complete = options.complete;
            return this.css('opacity', 1).fadeIn(options.duration || 300, complete);
        }

        if (name === 'scroll') {
            return this.each(function () {
                var container = options.container ? $(options.container) : $(window);
                if (!container.length) {
                    return;
                }
                container.animate({ scrollTop: container.prop('scrollHeight') }, options.duration || 500);
            });
        }

        return this;
    };
})(jQuery);
