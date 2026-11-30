/*
 * steps: the card being talked about gets an accent number. Each card's
 * data-at is when it enters; it stays "active" until the next one enters.
 */
MotionKit.register("steps", function (k) {
  var cards = k.stage.querySelectorAll(".step");
  cards.forEach(function (card, i) {
    var t = parseFloat(card.getAttribute("data-at"));
    k.tl.set(card, { attr: { "data-active": "1" } }, t);
    if (i > 0) k.tl.set(cards[i - 1], { attr: { "data-active": "0" } }, t);
  });
});
