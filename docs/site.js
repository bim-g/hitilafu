// Copy buttons and table-of-contents highlighting for the Hitilafu site.
(function () {
    'use strict';

    function copyText(text, button) {
        var done = function () {
            var label = button.textContent;
            button.textContent = 'Copied';
            setTimeout(function () { button.textContent = label; }, 1600);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(done, function () {
                button.textContent = 'Press Ctrl+C';
            });
            return;
        }

        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.position = 'absolute';
        area.style.left = '-9999px';
        document.body.appendChild(area);
        area.select();
        try {
            document.execCommand('copy');
            done();
        } catch (e) {
            button.textContent = 'Press Ctrl+C';
        }
        document.body.removeChild(area);
    }

    // Buttons pointing at an element: <button data-copy="#id">
    document.querySelectorAll('[data-copy]').forEach(function (button) {
        button.addEventListener('click', function () {
            var target = document.querySelector(button.getAttribute('data-copy'));
            if (target) {
                copyText(target.textContent.trim(), button);
            }
        });
    });

    // A copy button on every code sample.
    document.querySelectorAll('pre.code').forEach(function (pre) {
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'copy-button';
        button.textContent = 'Copy';
        button.setAttribute('aria-label', 'Copy code');
        button.addEventListener('click', function () {
            copyText(pre.querySelector('code').textContent, button);
        });
        pre.appendChild(button);
    });

    // Mark the section currently in view in the documentation contents.
    var links = Array.prototype.slice.call(document.querySelectorAll('.toc a[href^="#"]'));
    if (!links.length || !('IntersectionObserver' in window)) {
        return;
    }

    var byId = {};
    links.forEach(function (link) {
        byId[link.getAttribute('href').slice(1)] = link;
    });

    var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
            if (!entry.isIntersecting) {
                return;
            }
            links.forEach(function (link) {
                link.classList.remove('is-current');
                link.removeAttribute('aria-current');
            });
            var current = byId[entry.target.id];
            if (current) {
                current.classList.add('is-current');
                current.setAttribute('aria-current', 'location');
            }
        });
    }, { rootMargin: '-15% 0px -75% 0px' });

    Object.keys(byId).forEach(function (id) {
        var section = document.getElementById(id);
        if (section) {
            observer.observe(section);
        }
    });
})();
