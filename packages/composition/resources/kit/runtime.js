/*
 * Scene kit runtime. Turns the markup of a generated page into one paused,
 * seekable GSAP timeline and defines the engine contract window.__mg.
 *
 * Times in the markup are absolute seconds from the video start (the PHP side
 * knows the timeline when it renders the scenes):
 *
 *   section.kit-scene[data-s][data-next][data-end][data-tin]   one scene
 *   data-in="rise" data-at="3.2" [data-dur] [data-ease]            entrance preset
 *   data-out="fade" data-out-at="7.9"                              exit preset
 *   data-fx='[{"at":4,"dur":0.6,"from":{},"to":{"x":30},"ease":"power2.inOut"}]'
 *   data-count='{"at":2,"dur":1.2,"from":0,"to":95,"dec":0,"prefix":"","suffix":"%"}'
 *   data-fit="360"   box at most 360 px tall: its .headline (or the box) shrinks to fit
 *
 * A scene type can ship a factory (scene.js) for motion the attributes can't
 * express: MotionKit.register("type", function (k) { ... }) runs once per
 * scene of that type with k = { tl, section, stage, scene, cue, at }.
 *
 * Determinism: no clocks, no randomness; seek(t) only moves the timeline.
 */
(function () {
  var D = window.__mgData;
  var root = document.getElementById("root");
  var tl = gsap.timeline({ paused: true });
  var num = function (v, d) { var n = parseFloat(v); return isFinite(n) ? n : d; };
  var calm = root.getAttribute("data-motion") === "calm";

  var IN = {
    pop: function (el, t) { tl.fromTo(el, { opacity: 0, scale: 0.4 }, { opacity: 1, scale: 1, duration: 0.5, ease: "back.out(1.9)" }, t); },
    rise: function (el, t) { tl.fromTo(el, { opacity: 0, y: 80 }, { opacity: 1, y: 0, duration: 0.7, ease: "expo.out" }, t); },
    drop: function (el, t) { tl.fromTo(el, { opacity: 0, y: -420, rotation: -6 }, { opacity: 1, y: 0, rotation: 0, duration: 0.75, ease: "back.out(1.4)" }, t); },
    blur: function (el, t) { tl.fromTo(el, { opacity: 0, filter: "blur(14px)" }, { opacity: 1, filter: "blur(0px)", duration: 0.3, ease: "power2.out" }, t); },
    word: function (el, t) { tl.fromTo(el, { opacity: 0, y: 26, filter: "blur(8px)" }, { opacity: 1, y: 0, filter: "blur(0px)", duration: 0.32, ease: "expo.out" }, t); },
    slam: function (el, t) { tl.fromTo(el, { opacity: 0, scale: 2.6 }, { opacity: 1, scale: 1, duration: 0.34, ease: "power4.out" }, t); },
    stamp: function (el, t) { tl.fromTo(el, { opacity: 0, scale: 3, rotation: -28 }, { opacity: 1, scale: 1, rotation: -9, duration: 0.3, ease: "power4.out" }, t); },
    wipe: function (el, t) { tl.fromTo(el, { clipPath: "inset(0% 100% 0% 0%)" }, { clipPath: "inset(0% 0% 0% 0%)", duration: 0.55, ease: "power3.inOut" }, t); },
    wipeup: function (el, t) { tl.fromTo(el, { clipPath: "inset(100% 0% 0% 0%)" }, { clipPath: "inset(0% 0% 0% 0%)", duration: 0.55, ease: "power3.inOut" }, t); },
    left: function (el, t) { tl.fromTo(el, { opacity: 0, x: -300 }, { opacity: 1, x: 0, duration: 0.65, ease: "expo.out" }, t); },
    right: function (el, t) { tl.fromTo(el, { opacity: 0, x: 300 }, { opacity: 1, x: 0, duration: 0.65, ease: "expo.out" }, t); },
    grow: function (el, t, d) { tl.fromTo(el, { scaleX: 0 }, { scaleX: 1, duration: num(d.dur, 0.55), ease: d.ease || "power3.inOut" }, t); },
    growy: function (el, t, d) { tl.fromTo(el, { scaleY: 0 }, { scaleY: 1, duration: num(d.dur, 0.55), ease: d.ease || "power3.out" }, t); },
    zoom: function (el, t) { tl.fromTo(el, { opacity: 0, scale: 0.6 }, { opacity: 1, scale: 1, duration: 0.6, ease: "expo.out" }, t); },
    spin: function (el, t) { tl.fromTo(el, { opacity: 0, scale: 0, rotation: -160 }, { opacity: 1, scale: 1, rotation: 0, duration: 0.7, ease: "back.out(1.6)" }, t); },
    fade: function (el, t, d) { tl.fromTo(el, { opacity: 0 }, { opacity: 1, duration: num(d.dur, 0.4), ease: "power1.out" }, t); },
    draw: function (el, t, d) { tl.fromTo(el, { strokeDashoffset: 1 }, { strokeDashoffset: 0, duration: num(d.dur, 0.6), ease: "power2.inOut" }, t); },
  };

  // Sober themes: the same presets without bounce, spin or overshoot.
  if (calm) {
    IN.pop = function (el, t) { tl.fromTo(el, { opacity: 0, scale: 0.9 }, { opacity: 1, scale: 1, duration: 0.5, ease: "power3.out" }, t); };
    IN.drop = function (el, t) { tl.fromTo(el, { opacity: 0, y: -60 }, { opacity: 1, y: 0, duration: 0.7, ease: "expo.out" }, t); };
    IN.spin = function (el, t) { tl.fromTo(el, { opacity: 0, scale: 0.8 }, { opacity: 1, scale: 1, duration: 0.6, ease: "expo.out" }, t); };
    IN.slam = function (el, t) { tl.fromTo(el, { opacity: 0, scale: 1.18 }, { opacity: 1, scale: 1, duration: 0.55, ease: "expo.out" }, t); };
    IN.stamp = function (el, t) { tl.fromTo(el, { opacity: 0, scale: 1.3, rotation: -9 }, { opacity: 1, scale: 1, rotation: -9, duration: 0.45, ease: "expo.out" }, t); };
  }

  var OUT = {
    fade: function (el, t) { tl.to(el, { opacity: 0, duration: 0.25, ease: "power1.in" }, t); },
    blur: function (el, t) { tl.to(el, { opacity: 0, filter: "blur(12px)", duration: 0.22, ease: "power2.in" }, t); },
    up: function (el, t) { tl.to(el, { opacity: 0, y: -120, duration: 0.4, ease: "power3.in" }, t); },
    shrink: function (el, t) { tl.to(el, { opacity: 0, scale: 0.3, duration: 0.35, ease: "power3.in" }, t); },
    dim: function (el, t) { tl.to(el, { opacity: 0.28, duration: 0.3, ease: "power1.inOut" }, t); },
  };

  // Scene transitions: the incoming scene's stage enters over `d` seconds (the
  // overlap with the previous scene); some also move the outgoing stage.
  var TIN = {
    cut: function () {},
    fade: function (st, t, d) { tl.fromTo(st, { opacity: 0 }, { opacity: 1, duration: d, ease: "power1.inOut" }, t); },
    wipe: function (st, t, d) { tl.fromTo(st, { clipPath: "inset(0% 100% 0% 0%)" }, { clipPath: "inset(0% 0% 0% 0%)", duration: d, ease: "power3.inOut" }, t); },
    rise: function (st, t, d, prev) {
      tl.fromTo(st, { y: 1080 }, { y: 0, duration: d, ease: "power3.inOut" }, t);
      if (prev) tl.to(prev, { y: -360, duration: d, ease: "power3.inOut" }, t);
    },
    whip: function (st, t, d, prev) {
      tl.fromTo(st, { x: 1920, filter: "blur(18px)" }, { x: 0, filter: "blur(0px)", duration: d, ease: "power3.inOut" }, t);
      if (prev) tl.to(prev, { x: -1920, filter: "blur(18px)", duration: d, ease: "power3.inOut" }, t);
    },
    zoom: function (st, t, d, prev) {
      tl.fromTo(st, { opacity: 0, scale: 1.25 }, { opacity: 1, scale: 1, duration: d, ease: "expo.out" }, t);
      if (prev) tl.to(prev, { opacity: 0, scale: 0.8, duration: d * 0.6, ease: "power3.in" }, t);
    },
    iris: function (st, t, d) { tl.fromTo(st, { clipPath: "circle(0% at 50% 50%)" }, { clipPath: "circle(120% at 50% 50%)", duration: d, ease: "power2.inOut" }, t); },
  };

  // Elements of a scene stay at their "from" state until their tween starts.
  var factories = (window.MotionKit && window.MotionKit.factories) || {};
  var counters = [];
  var sections = Array.prototype.slice.call(root.querySelectorAll(".kit-scene"));

  sections.forEach(function (sc, i) {
    var st = sc.querySelector(".stage");
    var s = num(sc.getAttribute("data-s"), 0);
    var next = num(sc.getAttribute("data-next"), s);
    var end = num(sc.getAttribute("data-end"), D.duration);
    tl.set(sc, { visibility: "visible" }, s);
    if (end < D.duration) tl.set(sc, { visibility: "hidden" }, end);
    if (i > 0) {
      var prev = sections[i - 1];
      var overlap = Math.max(0.01, num(prev.getAttribute("data-end"), s) - s);
      (TIN[sc.getAttribute("data-tin")] || TIN.cut)(st, s, overlap, prev.querySelector(".stage"));
    }
    var data = D.scenes[i] || {};
    var factory = factories[sc.getAttribute("data-type")];
    if (factory) {
      var clamp = function (t) { return Math.min(Math.max(t, s + 0.2), Math.max(s + 0.2, next - 0.45)); };
      factory({
        tl: tl, section: sc, stage: st, scene: data,
        at: function (f) { return clamp(s + 0.2 + f * (next - s - 0.2)); },
        cue: function (name, f) { return data.cues && name in data.cues ? clamp(data.cues[name] - 0.2) : clamp(s + 0.2 + f * (next - s - 0.2)); },
      });
    }
  });

  root.querySelectorAll("[data-in]").forEach(function (el) {
    var f = IN[el.getAttribute("data-in")];
    if (f) f(el, num(el.getAttribute("data-at"), 0), el.dataset);
  });
  root.querySelectorAll("[data-count]").forEach(function (el) {
    var c = JSON.parse(el.getAttribute("data-count"));
    var o = { v: c.from || 0, el: el, c: c };
    counters.push(o);
    tl.to(o, { v: c.to, duration: c.dur || 1, ease: c.ease || "power2.out" }, c.at);
  });
  root.querySelectorAll("[data-fx]").forEach(function (el) {
    JSON.parse(el.getAttribute("data-fx")).forEach(function (k) {
      var vars = Object.assign({ duration: k.dur || 0.5, ease: k.ease || "power3.inOut" }, k.to);
      if (k.from) tl.fromTo(el, k.from, vars, k.at);
      else tl.to(el, vars, k.at);
    });
  });
  root.querySelectorAll("[data-out]").forEach(function (el) {
    var f = OUT[el.getAttribute("data-out")];
    if (f) f(el, num(el.getAttribute("data-out-at"), 0));
  });
  tl.set({}, {}, D.duration);

  var group = function (s) { return s.replace(/\B(?=(\d{3})+(?!\d))/g, ","); };
  var paint = function () {
    counters.forEach(function (o) {
      var c = o.c;
      var fixed = o.v.toFixed(c.dec || 0).split(".");
      var text = (c.group === false ? fixed[0] : group(fixed[0])) + (fixed[1] ? "." + fixed[1] : "");
      o.el.textContent = (c.prefix || "") + text + (c.suffix || "");
    });
  };

  // Shrink text that doesn't fit its box (a long title on a card). Runs once,
  // after the fonts load, so it measures the real glyphs; layout ignores the
  // timeline's transforms and visibility, so every scene can be measured now.
  var fit = function () {
    root.querySelectorAll("[data-fit]").forEach(function (box) {
      var max = num(box.getAttribute("data-fit"), 0);
      var text = box.querySelector(".headline") || box;
      var size = parseFloat(getComputedStyle(text).fontSize);
      var min = size * 0.5;
      while (max > 0 && box.offsetHeight > max && size > min) {
        size *= 0.95;
        text.style.fontSize = size.toFixed(1) + "px";
      }
    });
  };

  // Load every declared font face (hidden scenes might not trigger it), then
  // wait for images to decode, so frame 0 already has the final glyphs.
  var faces = [];
  document.fonts.forEach(function (f) { faces.push(f.load().catch(function () {})); });
  var images = Array.prototype.map.call(document.images, function (img) { return img.decode ? img.decode().catch(function () {}) : null; });

  window.__mg = {
    duration: D.duration,
    timeline: tl,
    ready: Promise.all(faces.concat(images)).then(fit),
    seek: function (t) {
      tl.seek(t, false);
      paint();
    },
  };
  window.__mg.seek(0);
})();
