/* AJonny Pay popup checkout.
   AJonnyPay.open({url: payment_url, onSuccess: fn, onClose: fn})
   onSuccess shudhu UI-er jonno; order deliver korar age server theke status/webhook verify korun. */
window.AJonnyPay = {
  open: function (o) {
    var w = window.open(o.url, 'ajonnypay', 'width=420,height=720');
    if (!w) { location.href = o.url; return; }
    var check = o.url + '&json=1', done = false;
    var t = setInterval(function () {
      fetch(check, {cache: 'no-store'}).then(function (r) { return r.json(); }).then(function (d) {
        if (done) return;
        if (d.status === 'paid') { done = true; clearInterval(t); w.close(); if (o.onSuccess) o.onSuccess(d); }
        else if (w.closed) { done = true; clearInterval(t); if (o.onClose) o.onClose(d); }
      }).catch(function () {});
    }, 4000);
  }
};
