(function () {
  'use strict';

  var Meet = window.HimsMeetPeer;
  var token = document.body.dataset.token;
  var statusEl = document.getElementById('meet-status');
  var assistantEl = document.getElementById('meet-assistant');
  var joinBtn = document.getElementById('meet-join');
  var muteBtn = document.getElementById('meet-mute');
  var leaveBtn = document.getElementById('meet-leave');
  var localVideo = document.getElementById('meet-local');
  var remoteVideo = document.getElementById('meet-remote');

  var guest = Array.from(crypto.getRandomValues(new Uint8Array(16)), function (b) {
    return b.toString(16).padStart(2, '0');
  }).join('');
  var stream = null;
  var peer = null;
  var iceServers = [];
  var after = 0;
  var joined = false;
  var sendChain = Promise.resolve();

  var ASSISTANT = {
    off: 'AI assistant: not listening yet',
    listening: 'AI assistant: listening and taking notes',
    paused: 'AI assistant: paused',
  };

  function call(action, extra) {
    return Meet.post('/api/meet/guest.php', Object.assign({ action: action, t: token, guest: guest }, extra || {}));
  }

  function send(type, data) {
    sendChain = sendChain.then(function () {
      return call('signal', { type: type, payload: JSON.stringify(data) });
    }).catch(function () { /* the connection state will show any real failure */ });
  }

  function setAssistant(state) {
    assistantEl.dataset.state = state;
    assistantEl.textContent = ASSISTANT[state];
  }

  function leave(message) {
    joined = false;
    if (peer) peer.close();
    peer = null;
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    stream = null;
    localVideo.srcObject = remoteVideo.srcObject = null;
    setAssistant('off');
    statusEl.textContent = message;
    joinBtn.hidden = false;
    joinBtn.disabled = false;
    muteBtn.hidden = leaveBtn.hidden = true;
  }

  function onSignal(type, data) {
    if (type === 'state') {
      setAssistant(ASSISTANT[data] ? data : 'off');
    } else if (type === 'bye') {
      leave('The consultation has ended. You can close this page.');
      joinBtn.hidden = true;
    } else {
      if (type === 'offer') {
        if (peer) peer.close();
        peer = Meet.createPeer({
          iceServers: iceServers,
          localStream: stream,
          send: send,
          onRemote: function (remote) { remoteVideo.srcObject = remote; },
          onState: function (state) {
            if (state === 'connected') statusEl.textContent = 'You are connected.';
            if (state === 'disconnected') statusEl.textContent = 'Connection interrupted, trying again…';
            if (state === 'failed') statusEl.textContent = 'Could not connect. Check your internet and join again.';
          },
        });
      }
      if (peer) peer.handle(type, data);
    }
  }

  function poll() {
    if (!joined) return;
    call('poll', { after: after }).then(function (res) {
      if (!joined) return;
      if (!res.success) {
        leave(res.error);
        if (res.ended) joinBtn.hidden = true;
        return;
      }
      res.signals.forEach(function (s) {
        after = Number(s.id);
        if (joined) onSignal(s.type, JSON.parse(s.payload));
      });
    }).catch(function () { /* offline for a moment: keep polling */ })
      .then(function () { setTimeout(poll, 1000); });
  }

  joinBtn.addEventListener('click', function () {
    if (!navigator.mediaDevices) {
      statusEl.textContent = 'This browser cannot use the microphone here. Open the https link in Chrome or Safari.';
      return;
    }
    joinBtn.disabled = true;
    statusEl.textContent = 'Allow access to your microphone and camera…';
    Meet.getMedia().then(function (media) {
      stream = media;
      localVideo.srcObject = media;
      return call('join').then(function (res) {
        if (!res.success) { leave(res.error); return; }
        iceServers = res.iceServers;
        joined = true;
        statusEl.textContent = 'Waiting for the doctor to let you in…';
        joinBtn.hidden = true;
        muteBtn.hidden = leaveBtn.hidden = false;
        muteBtn.textContent = 'Mute';
        poll();
      });
    }).catch(function () {
      leave('Microphone access is needed. Allow it in your browser, then join again.');
    });
  });

  muteBtn.addEventListener('click', function () {
    var track = stream && stream.getAudioTracks()[0];
    if (!track) return;
    track.enabled = !track.enabled;
    muteBtn.textContent = track.enabled ? 'Mute' : 'Unmute';
  });

  leaveBtn.addEventListener('click', function () {
    leave('You left the consultation.');
  });
})();
