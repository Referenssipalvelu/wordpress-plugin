/**
 * Visitor panel enhancement: updates a reference list in place.
 *
 * Without this script the panel is a plain GET form and the paging links
 * are plain links, so everything also works with a page load. With it,
 * each list (.refservice-list) asks the plugin's list endpoint for its
 * results region and pushes the new address; back and forward restore it.
 * Any failure falls back to loading the target address.
 *
 * The count element (.refservice-count, aria-live="polite") is kept across
 * updates and only its text changes, so screen readers announce the new
 * count. Focus moves to the count only after a paging click, an explicit
 * submit (Enter in the search box) or a clear-filters click (whose link
 * may be replaced); checkbox and sort changes, the 400 ms typing update
 * and back/forward leave focus where it is.
 */
(function () {
  'use strict';

  var settings = window.refserviceFilters || {};
  var i18n = settings.i18n || {};
  var SEARCH_DELAY = 400;
  var LONG_GROUP = 8;
  var REQUEST_TIMEOUT = 10000;
  var OWN_SUFFIXES = ['q', 'sort', 'page', 'p', 's', 'c1', 'c2'];

  var canFetch = typeof window.fetch === 'function'
    && typeof settings.endpoint === 'string' && settings.endpoint !== ''
    && !!window.history && typeof window.history.pushState === 'function';

  var instances = [];

  function decode(value) {
    try {
      return decodeURIComponent(value.replace(/\+/g, ' '));
    } catch (e) {
      return value;
    }
  }

  function hasClass(el, name) {
    return (' ' + el.className + ' ').indexOf(' ' + name + ' ') !== -1;
  }

  function addClass(el, name) {
    if (!hasClass(el, name)) {
      el.className = (el.className ? el.className + ' ' : '') + name;
    }
  }

  function removeClass(el, name) {
    el.className = (' ' + el.className + ' ').replace(' ' + name + ' ', ' ').replace(/^\s+|\s+$/g, '');
  }

  /**
   * Raw "key=value" pairs of a query string (without "?"), as written.
   */
  function rawPairs(search) {
    var query = search.charAt(0) === '?' ? search.substring(1) : search;
    var pairs = [];
    var parts = query === '' ? [] : query.split('&');
    for (var i = 0; i < parts.length; i++) {
      if (parts[i] !== '') {
        pairs.push(parts[i]);
      }
    }
    return pairs;
  }

  /**
   * Decoded key of a raw pair, without a trailing "[]".
   */
  function pairKey(pair) {
    var eq = pair.indexOf('=');
    var key = decode(eq === -1 ? pair : pair.substring(0, eq));
    return key.replace(/\[\]$/, '');
  }

  function pairValue(pair) {
    var eq = pair.indexOf('=');
    return eq === -1 ? '' : decode(pair.substring(eq + 1));
  }

  function isOwn(instance, pair) {
    return instance.ownKeys.indexOf(pairKey(pair)) !== -1;
  }

  /**
   * Split the current address's query into this list's pairs and the rest.
   */
  function splitLocation(instance) {
    var all = rawPairs(window.location.search);
    var own = [];
    var others = [];
    for (var i = 0; i < all.length; i++) {
      (isOwn(instance, all[i]) ? own : others).push(all[i]);
    }
    return { own: own, others: others };
  }

  function encodePair(key, value) {
    return encodeURIComponent(key) + '=' + encodeURIComponent(value);
  }

  /**
   * This list's parameters from its form: search, ticked ids per group as
   * CSV, and the sort when it is not the owner's default. No page, so a
   * change of filters starts at page 1.
   */
  function formPairs(instance) {
    var form = instance.form;
    var prefix = instance.prefix;
    var pairs = [];
    var groups = {};
    var order = [];
    var i;

    var search = form.querySelector('input[name="' + prefix + 'q"]');
    if (search && search.value.replace(/^\s+|\s+$/g, '') !== '') {
      pairs.push(encodePair(prefix + 'q', search.value.replace(/^\s+|\s+$/g, '')));
    }

    var boxes = form.querySelectorAll('input[type="checkbox"]');
    for (i = 0; i < boxes.length; i++) {
      var name = boxes[i].name.replace(/\[\]$/, '');
      if (name.indexOf(prefix) !== 0) {
        continue;
      }
      if (!groups.hasOwnProperty(name)) {
        groups[name] = [];
        order.push(name);
      }
      if (boxes[i].checked && boxes[i].value !== '') {
        groups[name].push(boxes[i].value);
      }
    }
    for (i = 0; i < order.length; i++) {
      if (groups[order[i]].length) {
        pairs.push(encodePair(order[i], groups[order[i]].join(',')));
      }
    }

    var sort = form.querySelector('select[name="' + prefix + 'sort"]');
    if (sort && sort.value !== '' && sort.value !== sort.getAttribute('data-refservice-default')) {
      pairs.push(encodePair(prefix + 'sort', sort.value));
    }

    return pairs;
  }

  /**
   * Path and query of the page with this list's pairs replaced.
   */
  function targetAddress(others, own) {
    var all = others.concat(own);
    return window.location.pathname + (all.length ? '?' + all.join('&') : '');
  }

  /**
   * Put the form fields in line with this list's pairs in the address
   * (after back or forward).
   */
  function syncForm(instance, own) {
    var form = instance.form;
    var prefix = instance.prefix;
    var values = {};
    var i;

    for (i = 0; i < own.length; i++) {
      var key = pairKey(own[i]);
      var value = pairValue(own[i]);
      values[key] = values.hasOwnProperty(key) ? values[key] + ',' + value : value;
    }

    var search = form.querySelector('input[name="' + prefix + 'q"]');
    if (search) {
      search.value = values.hasOwnProperty(prefix + 'q') ? values[prefix + 'q'] : '';
    }

    var boxes = form.querySelectorAll('input[type="checkbox"]');
    for (i = 0; i < boxes.length; i++) {
      var name = boxes[i].name.replace(/\[\]$/, '');
      var ids = values.hasOwnProperty(name) ? values[name].split(',') : [];
      boxes[i].checked = ids.indexOf(boxes[i].value) !== -1;
    }

    var sort = form.querySelector('select[name="' + prefix + 'sort"]');
    if (sort) {
      var wanted = values.hasOwnProperty(prefix + 'sort') ? values[prefix + 'sort'] : sort.getAttribute('data-refservice-default');
      for (i = 0; i < sort.options.length; i++) {
        if (sort.options[i].value === wanted) {
          sort.selectedIndex = i;
          break;
        }
      }
    }

    for (i = 0; i < instance.groupSyncs.length; i++) {
      instance.groupSyncs[i]();
    }
  }

  /**
   * Replace the results region's content with the region in `html`. The
   * existing count element stays in place and gets the new text.
   */
  function swapResults(instance, html) {
    var region = instance.results;
    var holder = document.createElement('div');
    holder.innerHTML = html;
    var fresh = holder.querySelector('.refservice-results') || holder;
    var oldCount = region.querySelector('.refservice-count');
    var newCount = fresh.querySelector('.refservice-count');

    if (oldCount && newCount && newCount.parentNode === fresh && oldCount.parentNode === region) {
      var child = region.firstChild;
      while (child) {
        var next = child.nextSibling;
        if (child !== oldCount) {
          region.removeChild(child);
        }
        child = next;
      }
      var before = true;
      while (fresh.firstChild) {
        var node = fresh.firstChild;
        if (node === newCount) {
          before = false;
          fresh.removeChild(node);
          continue;
        }
        if (before) {
          region.insertBefore(node, oldCount);
        } else {
          region.appendChild(node);
        }
      }
      oldCount.textContent = newCount.textContent;
      return oldCount;
    }

    region.innerHTML = '';
    while (fresh.firstChild) {
      region.appendChild(fresh.firstChild);
    }
    return region.querySelector('.refservice-count');
  }

  function initCarousels(region) {
    if (typeof window.refserviceInitCarousel !== 'function') {
      return;
    }
    var wrappers = region.querySelectorAll('.refservice-carousel-wrapper');
    for (var i = 0; i < wrappers.length; i++) {
      window.refserviceInitCarousel(wrappers[i]);
    }
  }

  function setBusy(instance, busy) {
    var region = instance.results;
    var count = region.querySelector('.refservice-count');
    if (busy) {
      region.setAttribute('aria-busy', 'true');
      addClass(region, 'refservice-loading');
      // Visible progress in place of the count; the new count replaces it.
      if (count && i18n.loading) {
        if (count.textContent !== i18n.loading) {
          instance.countText = count.textContent;
        }
        count.textContent = i18n.loading;
      }
    } else {
      region.removeAttribute('aria-busy');
      removeClass(region, 'refservice-loading');
    }
  }

  /**
   * A page restored from the back/forward cache keeps the loading state it
   * had when the visitor left (e.g. during a fallback navigation): clear it.
   *
   * @param {Event} event The pageshow event.
   */
  function onPageShow(event) {
    if (!event.persisted) {
      return;
    }
    for (var i = 0; i < instances.length; i++) {
      var instance = instances[i];
      setBusy(instance, false);
      var count = instance.results.querySelector('.refservice-count');
      if (count && i18n.loading && count.textContent === i18n.loading && typeof instance.countText === 'string') {
        count.textContent = instance.countText;
      }
    }
  }

  /**
   * Move focus to the list's count (or the region when there is none).
   */
  function focusCount(instance) {
    var count = instance.results.querySelector('.refservice-count');
    var focusTarget = count || instance.results;
    if (!count) {
      focusTarget.setAttribute('tabindex', '-1');
    }
    focusTarget.focus();
  }

  /**
   * Record the list's state in the history: this list's pairs from the
   * server's canonical address, the other lists' pairs from the address as
   * it is now (another list may have changed while this request ran).
   *
   * @param {Object}  instance The list.
   * @param {Array}   own      This list's requested pairs (used when the server sent no address).
   * @param {string}  serverUrl The `url` of the response.
   * @param {boolean} search   A debounced search update: replaces the previous
   *                           entry when that was one of this list's too.
   */
  function recordHistory(instance, own, serverUrl, search) {
    var canonical = own;
    if (typeof serverUrl === 'string' && serverUrl !== '') {
      var query = serverUrl.indexOf('?') === -1 ? '' : serverUrl.substring(serverUrl.indexOf('?') + 1).split('#')[0];
      var pairs = rawPairs(query);
      canonical = [];
      for (var i = 0; i < pairs.length; i++) {
        if (isOwn(instance, pairs[i])) {
          canonical.push(pairs[i]);
        }
      }
    }
    var address = targetAddress(splitLocation(instance).others, canonical);
    var here = window.location.pathname + window.location.search;
    var previous = window.history.state;
    var state = { refservice: instance.prefix, search: !!search };

    if (address === here) {
      // Only ever downgrade: a search entry may become an explicit one,
      // never the other way round.
      if (!search && (!previous || previous.search !== false)) {
        window.history.replaceState(state, '', address);
      }
    } else if (search && previous && previous.refservice === instance.prefix && previous.search) {
      window.history.replaceState(state, '', address);
    } else {
      window.history.pushState(state, '', address);
    }

    instance.current = splitLocation(instance).own.join('&');
    instance.requested = instance.current;
  }

  /**
   * Load the list for an address.
   *
   * @param {Object}  instance The list.
   * @param {Array}   others   Pairs of the address that are not this list's.
   * @param {Array}   own      This list's pairs.
   * @param {Object}  options  push: record the address in the history;
   *                           search: a debounced search update (see recordHistory);
   *                           focus: move focus to the count.
   */
  function load(instance, others, own, options) {
    var target = targetAddress(others, own);
    var ownKey = own.join('&');

    if (ownKey === instance.requested) {
      // Already shown or on its way: only honour an explicit focus request.
      var inFlight = instance.timer !== null;
      if (options.focus) {
        if (inFlight) {
          instance.pendingFocus = true;
        } else {
          focusCount(instance);
        }
      }
      // An explicit apply ends a search session: the next pause starts a new entry.
      if (options.push && !options.search) {
        if (inFlight) {
          instance.pendingSearch = false;
        } else if (window.history.state && window.history.state.search && window.history.state.refservice === instance.prefix) {
          window.history.replaceState({ refservice: instance.prefix, search: false }, '', window.location.pathname + window.location.search);
        }
      }
      return;
    }

    if (!canFetch) {
      window.location.href = target;
      return;
    }

    instance.requested = ownKey;
    instance.sequence++;
    var sequence = instance.sequence;
    instance.pendingFocus = !!options.focus;
    instance.pendingSearch = !!options.search;

    if (instance.controller) {
      instance.controller.abort();
    }
    instance.controller = typeof window.AbortController === 'function' ? new window.AbortController() : null;
    if (instance.timer !== null) {
      window.clearTimeout(instance.timer);
    }
    // A slow answer falls back to loading the page.
    instance.timer = window.setTimeout(function () {
      instance.timer = null;
      if (sequence !== instance.sequence) {
        return;
      }
      instance.sequence++;
      if (instance.controller) {
        instance.controller.abort();
      }
      window.location.href = target;
    }, REQUEST_TIMEOUT);

    var endpoint = settings.endpoint;
    var url = endpoint + (endpoint.indexOf('?') === -1 ? '?' : '&')
      + 'token=' + encodeURIComponent(instance.token)
      + '&base=' + encodeURIComponent(target)
      + (own.length ? '&' + own.join('&') : '');

    var fetchOptions = { method: 'GET', headers: { Accept: 'application/json' } };
    if (instance.controller) {
      fetchOptions.signal = instance.controller.signal;
    }

    setBusy(instance, true);

    function settle() {
      instance.controller = null;
      if (instance.timer !== null) {
        window.clearTimeout(instance.timer);
        instance.timer = null;
      }
    }

    function fail(error) {
      if (error && error.name === 'AbortError') {
        return;
      }
      if (sequence !== instance.sequence) {
        return;
      }
      settle();
      window.location.href = target;
    }

    window.fetch(url, fetchOptions).then(function (response) {
      if (response.status !== 200) {
        throw new Error('status ' + response.status);
      }
      return response.json();
    }).then(function (json) {
      if (sequence !== instance.sequence) {
        return;
      }
      if (!json || typeof json.html !== 'string') {
        throw new Error('bad response');
      }
      settle();
      setBusy(instance, false);
      swapResults(instance, json.html);
      instance.current = ownKey;
      initCarousels(instance.results);

      if (options.push) {
        recordHistory(instance, own, json.url, instance.pendingSearch);
      }

      if (instance.pendingFocus) {
        instance.pendingFocus = false;
        focusCount(instance);
      }
    })['catch'](fail);
  }

  function applyForm(instance, focus, search) {
    if (instance.searchTimer !== null) {
      window.clearTimeout(instance.searchTimer);
      instance.searchTimer = null;
    }
    var parts = splitLocation(instance);
    load(instance, parts.others, formPairs(instance), { push: true, focus: focus, search: !!search });
  }

  function applyPage(instance, page) {
    var parts = splitLocation(instance);
    var own = [];
    for (var i = 0; i < parts.own.length; i++) {
      if (pairKey(parts.own[i]) !== instance.prefix + 'page') {
        own.push(parts.own[i]);
      }
    }
    if (page > 1) {
      own.push(encodePair(instance.prefix + 'page', String(page)));
    }
    load(instance, parts.others, own, { push: true, focus: true });
  }

  function applyClear(instance) {
    var parts = splitLocation(instance);
    syncForm(instance, []);
    load(instance, parts.others, [], { push: true, focus: true });
  }

  function isPlainClick(event) {
    return event.button === 0 && !event.metaKey && !event.ctrlKey && !event.shiftKey && !event.altKey;
  }

  /**
   * Collapse a long group after LONG_GROUP items, with a toggle button.
   * Starts expanded when a hidden item is ticked, and expands again when
   * back or forward ticks one (instance.groupSyncs, run by syncForm).
   */
  function collapseGroup(instance, fieldset, index) {
    var list = fieldset.querySelector('.refservice-filter-items');
    if (!list) {
      return;
    }
    var items = list.querySelectorAll('.refservice-filter-item');
    if (items.length <= LONG_GROUP) {
      return;
    }

    if (!list.id) {
      list.id = 'refservice-filter-items-' + index;
    }

    function hiddenItemChecked() {
      for (var i = LONG_GROUP; i < items.length; i++) {
        var box = items[i].querySelector('input[type="checkbox"]');
        if (box && box.checked) {
          return true;
        }
      }
      return false;
    }

    var expanded = hiddenItemChecked();

    var button = document.createElement('button');
    button.type = 'button';
    button.className = 'refservice-filter-toggle';
    button.setAttribute('aria-controls', list.id);

    function render() {
      for (var j = LONG_GROUP; j < items.length; j++) {
        if (expanded) {
          removeClass(items[j], 'refservice-filter-item-hidden');
        } else {
          addClass(items[j], 'refservice-filter-item-hidden');
        }
      }
      button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      button.textContent = expanded ? (i18n.showFewer || 'Show fewer') : (i18n.showAll || 'Show all');
    }

    button.addEventListener('click', function () {
      expanded = !expanded;
      render();
    });

    list.parentNode.insertBefore(button, list.nextSibling);
    render();

    instance.groupSyncs.push(function () {
      if (!expanded && hiddenItemChecked()) {
        expanded = true;
        render();
      }
    });
  }

  function initInstance(wrapper, index) {
    var form = wrapper.querySelector('form.refservice-filters');
    var results = wrapper.querySelector('.refservice-results');
    var token = wrapper.getAttribute('data-refservice-token');
    if (!form || !results || !token) {
      return;
    }
    var prefix = form.getAttribute('data-refservice-prefix') || '';
    if (!/^rs\d*_$/.test(prefix)) {
      return;
    }

    var instance = {
      wrapper: wrapper,
      form: form,
      results: results,
      token: token,
      prefix: prefix,
      ownKeys: [],
      current: '',
      requested: '',
      sequence: 0,
      controller: null,
      timer: null,
      pendingFocus: false,
      pendingSearch: false,
      searchTimer: null,
      groupSyncs: []
    };
    for (var i = 0; i < OWN_SUFFIXES.length; i++) {
      instance.ownKeys.push(prefix + OWN_SUFFIXES[i]);
    }
    instance.current = splitLocation(instance).own.join('&');
    instance.requested = instance.current;
    instances.push(instance);

    var groups = form.querySelectorAll('.refservice-filter-group-long');
    for (i = 0; i < groups.length; i++) {
      collapseGroup(instance, groups[i], prefix + index + '-' + i);
    }

    var submit = form.querySelector('.refservice-filter-submit');
    if (submit) {
      addClass(submit, 'refservice-js-hidden');
    }

    form.addEventListener('submit', function (event) {
      event.preventDefault();
      applyForm(instance, true);
    });

    form.addEventListener('change', function (event) {
      var field = event.target;
      // Focus stays on the control; the live count announces the result.
      if (field.type === 'checkbox' || field.tagName === 'SELECT') {
        applyForm(instance, false);
      }
    });

    var search = form.querySelector('input[name="' + prefix + 'q"]');
    if (search) {
      search.addEventListener('input', function () {
        if (instance.searchTimer !== null) {
          window.clearTimeout(instance.searchTimer);
        }
        instance.searchTimer = window.setTimeout(function () {
          instance.searchTimer = null;
          applyForm(instance, false, true);
        }, SEARCH_DELAY);
      });
    }

    wrapper.addEventListener('click', function (event) {
      if (!isPlainClick(event)) {
        return;
      }
      var el = event.target;
      while (el && el !== wrapper && el.tagName !== 'A') {
        el = el.parentNode;
      }
      if (!el || el === wrapper) {
        return;
      }
      if (el.hasAttribute('data-refservice-page')) {
        var page = parseInt(el.getAttribute('data-refservice-page'), 10);
        if (page > 0) {
          event.preventDefault();
          applyPage(instance, page);
        }
      } else if (hasClass(el, 'refservice-clear-filters')) {
        event.preventDefault();
        applyClear(instance);
      }
    });
  }

  function onPopState() {
    for (var i = 0; i < instances.length; i++) {
      var instance = instances[i];
      var parts = splitLocation(instance);
      var ownKey = parts.own.join('&');
      if (ownKey === instance.current && ownKey === instance.requested) {
        continue;
      }
      syncForm(instance, parts.own);
      load(instance, parts.others, parts.own, { push: false, focus: false });
    }
  }

  function initAll() {
    var wrappers = document.querySelectorAll('.refservice-list[data-refservice-token]');
    for (var i = 0; i < wrappers.length; i++) {
      initInstance(wrappers[i], i);
    }
    if (instances.length && canFetch) {
      window.addEventListener('popstate', onPopState);
    }
    if (instances.length) {
      window.addEventListener('pageshow', onPageShow);
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initAll);
  } else {
    initAll();
  }
})();
