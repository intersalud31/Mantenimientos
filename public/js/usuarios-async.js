/******/ (() => { // webpackBootstrap
var __webpack_exports__ = {};
/*!****************************************!*\
  !*** ./resources/js/usuarios-async.js ***!
  \****************************************/
function _regenerator() { /*! regenerator-runtime -- Copyright (c) 2014-present, Facebook, Inc. -- license (MIT): https://github.com/babel/babel/blob/main/packages/babel-helpers/LICENSE */ var e, t, r = "function" == typeof Symbol ? Symbol : {}, n = r.iterator || "@@iterator", o = r.toStringTag || "@@toStringTag"; function i(r, n, o, i) { var c = n && n.prototype instanceof Generator ? n : Generator, u = Object.create(c.prototype); return _regeneratorDefine2(u, "_invoke", function (r, n, o) { var i, c, u, f = 0, p = o || [], y = !1, G = { p: 0, n: 0, v: e, a: d, f: d.bind(e, 4), d: function d(t, r) { return i = t, c = 0, u = e, G.n = r, a; } }; function d(r, n) { for (c = r, u = n, t = 0; !y && f && !o && t < p.length; t++) { var o, i = p[t], d = G.p, l = i[2]; r > 3 ? (o = l === n) && (u = i[(c = i[4]) ? 5 : (c = 3, 3)], i[4] = i[5] = e) : i[0] <= d && ((o = r < 2 && d < i[1]) ? (c = 0, G.v = n, G.n = i[1]) : d < l && (o = r < 3 || i[0] > n || n > l) && (i[4] = r, i[5] = n, G.n = l, c = 0)); } if (o || r > 1) return a; throw y = !0, n; } return function (o, p, l) { if (f > 1) throw TypeError("Generator is already running"); for (y && 1 === p && d(p, l), c = p, u = l; (t = c < 2 ? e : u) || !y;) { i || (c ? c < 3 ? (c > 1 && (G.n = -1), d(c, u)) : G.n = u : G.v = u); try { if (f = 2, i) { if (c || (o = "next"), t = i[o]) { if (!(t = t.call(i, u))) throw TypeError("iterator result is not an object"); if (!t.done) return t; u = t.value, c < 2 && (c = 0); } else 1 === c && (t = i["return"]) && t.call(i), c < 2 && (u = TypeError("The iterator does not provide a '" + o + "' method"), c = 1); i = e; } else if ((t = (y = G.n < 0) ? u : r.call(n, G)) !== a) break; } catch (t) { i = e, c = 1, u = t; } finally { f = 1; } } return { value: t, done: y }; }; }(r, o, i), !0), u; } var a = {}; function Generator() {} function GeneratorFunction() {} function GeneratorFunctionPrototype() {} t = Object.getPrototypeOf; var c = [][n] ? t(t([][n]())) : (_regeneratorDefine2(t = {}, n, function () { return this; }), t), u = GeneratorFunctionPrototype.prototype = Generator.prototype = Object.create(c); function f(e) { return Object.setPrototypeOf ? Object.setPrototypeOf(e, GeneratorFunctionPrototype) : (e.__proto__ = GeneratorFunctionPrototype, _regeneratorDefine2(e, o, "GeneratorFunction")), e.prototype = Object.create(u), e; } return GeneratorFunction.prototype = GeneratorFunctionPrototype, _regeneratorDefine2(u, "constructor", GeneratorFunctionPrototype), _regeneratorDefine2(GeneratorFunctionPrototype, "constructor", GeneratorFunction), GeneratorFunction.displayName = "GeneratorFunction", _regeneratorDefine2(GeneratorFunctionPrototype, o, "GeneratorFunction"), _regeneratorDefine2(u), _regeneratorDefine2(u, o, "Generator"), _regeneratorDefine2(u, n, function () { return this; }), _regeneratorDefine2(u, "toString", function () { return "[object Generator]"; }), (_regenerator = function _regenerator() { return { w: i, m: f }; })(); }
function _regeneratorDefine2(e, r, n, t) { var i = Object.defineProperty; try { i({}, "", {}); } catch (e) { i = 0; } _regeneratorDefine2 = function _regeneratorDefine(e, r, n, t) { function o(r, n) { _regeneratorDefine2(e, r, function (e) { return this._invoke(r, n, e); }); } r ? i ? i(e, r, { value: n, enumerable: !t, configurable: !t, writable: !t }) : e[r] = n : (o("next", 0), o("throw", 1), o("return", 2)); }, _regeneratorDefine2(e, r, n, t); }
function asyncGeneratorStep(n, t, e, r, o, a, c) { try { var i = n[a](c), u = i.value; } catch (n) { return void e(n); } i.done ? t(u) : Promise.resolve(u).then(r, o); }
function _asyncToGenerator(n) { return function () { var t = this, e = arguments; return new Promise(function (r, o) { var a = n.apply(t, e); function _next(n) { asyncGeneratorStep(a, r, o, _next, _throw, "next", n); } function _throw(n) { asyncGeneratorStep(a, r, o, _next, _throw, "throw", n); } _next(void 0); }); }; }
document.addEventListener('DOMContentLoaded', function () {
  var main = document.querySelector('[data-users-async]');
  if (!main) return;
  var actions = new Set(JSON.parse(main.dataset.usersAsync));
  var busy = false;
  var notify = function notify(message) {
    var error = arguments.length > 1 && arguments[1] !== undefined ? arguments[1] : false;
    var notice = document.querySelector('[data-users-save-message]');
    if (!notice) {
      notice = document.createElement('div');
      notice.dataset.usersSaveMessage = '';
      notice.style.cssText = 'position:fixed;bottom:20px;right:20px;max-width:90vw;z-index:10000';
      document.body.appendChild(notice);
    }
    notice.className = error ? 'notice error' : 'notice';
    notice.setAttribute('role', error ? 'alert' : 'status');
    notice.textContent = message;
  };

  // Capture before modal handlers disable buttons. Never retry a mutation.
  document.addEventListener('submit', /*#__PURE__*/function () {
    var _ref = _asyncToGenerator(/*#__PURE__*/_regenerator().m(function _callee(event) {
      var form, data, buttons, previous, position, response, result, doc, next, current, error, success, groups, modal, url, _t, _t2;
      return _regenerator().w(function (_context) {
        while (1) switch (_context.p = _context.n) {
          case 0:
            form = event.target;
            if (!(!(form instanceof HTMLFormElement) || !actions.has(new URL(form.action).pathname))) {
              _context.n = 1;
              break;
            }
            return _context.a(2);
          case 1:
            event.preventDefault();
            event.stopImmediatePropagation();
            if (!busy) {
              _context.n = 2;
              break;
            }
            return _context.a(2);
          case 2:
            busy = true;
            data = new FormData(form);
            buttons = Array.from(form.querySelectorAll('[type="submit"]'));
            previous = buttons.map(function (button) {
              return button.disabled;
            });
            buttons.forEach(function (button) {
              button.disabled = true;
            });
            position = {
              x: window.scrollX,
              y: window.scrollY
            };
            _context.p = 3;
            _context.n = 4;
            return fetch(form.action, {
              method: 'POST',
              body: data,
              credentials: 'same-origin',
              headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest'
              }
            });
          case 4:
            response = _context.v;
            if (!(response.status === 422)) {
              _context.n = 6;
              break;
            }
            _context.n = 5;
            return response.json();
          case 5:
            result = _context.v;
            notify(Object.values(result.errors || {}).flat().join(' ') || 'Revisa los campos.', true);
            return _context.a(2);
          case 6:
            if (response.ok) {
              _context.n = 7;
              break;
            }
            notify('No se pudo confirmar el guardado. Conservamos el formulario; verifica el estado antes de repetir. HTTP ' + response.status, true);
            return _context.a(2);
          case 7:
            _t = new DOMParser();
            _context.n = 8;
            return response.text();
          case 8:
            doc = _t.parseFromString.call(_t, _context.v, 'text/html');
            next = doc.querySelector('#usuarios-listado');
            current = document.querySelector('#usuarios-listado');
            if (!(!next || !current)) {
              _context.n = 9;
              break;
            }
            notify('La sesion pudo caducar o la respuesta no es valida. Verifica tu acceso antes de repetir.', true);
            return _context.a(2);
          case 9:
            error = doc.querySelector('main .notice.error');
            if (!error) {
              _context.n = 10;
              break;
            }
            notify(error.textContent.trim(), true);
            return _context.a(2);
          case 10:
            success = doc.querySelector('main .notice:not(.error)');
            if (success) {
              _context.n = 11;
              break;
            }
            notify('No se pudo confirmar el resultado. Verifica el listado antes de repetir.', true);
            return _context.a(2);
          case 11:
            groups = new Map(Array.from(current.querySelectorAll('[data-users-group-shell]')).map(function (shell) {
              var _shell$querySelector;
              return [(_shell$querySelector = shell.querySelector('.users-group-title')) === null || _shell$querySelector === void 0 ? void 0 : _shell$querySelector.textContent.trim(), shell.dataset.open];
            }));
            next.querySelectorAll('[data-users-group-shell]').forEach(function (shell) {
              var _shell$querySelector2;
              var state = groups.get((_shell$querySelector2 = shell.querySelector('.users-group-title')) === null || _shell$querySelector2 === void 0 ? void 0 : _shell$querySelector2.textContent.trim());
              if (state) shell.dataset.open = state;
            });
            current.replaceWith(next);
            document.dispatchEvent(new Event('panel:users-updated'));
            modal = form.closest('.user-modal-shell');
            if (modal) {
              modal.hidden = true;
              modal.setAttribute('aria-hidden', 'true');
              document.body.classList.remove('modal-open');
              form.reset();
            }
            url = new URL(window.location.href);
            url.searchParams["delete"]('editar_usuario_id');
            url.searchParams["delete"]('nuevo_usuario');
            window.history.replaceState({}, '', url);
            notify(success.textContent.trim());
            window.requestAnimationFrame(function () {
              return window.scrollTo(position.x, position.y);
            });
            _context.n = 13;
            break;
          case 12:
            _context.p = 12;
            _t2 = _context.v;
            notify('Conexion interrumpida: no se puede confirmar si se guardo. Conservamos los datos; verifica antes de repetir.', true);
          case 13:
            _context.p = 13;
            busy = false;
            buttons.forEach(function (button, index) {
              button.disabled = previous[index];
            });
            return _context.f(13);
          case 14:
            return _context.a(2);
        }
      }, _callee, null, [[3, 12, 13, 14]]);
    }));
    return function (_x) {
      return _ref.apply(this, arguments);
    };
  }(), true);
});
/******/ })()
;