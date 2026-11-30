/* Registry for scene factories (scene.js files). Loaded before them and the runtime. */
window.MotionKit = window.MotionKit || {
  factories: {},
  register: function (type, factory) { this.factories[type] = factory; },
};
