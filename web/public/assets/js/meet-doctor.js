(function () {
  'use strict';

  /**
   * The doctor's side of the online consultation room. The AI assistant is the
   * recorder in app.js: it starts when the patient connects, hears the doctor's
   * microphone and the patient's call audio separately, and documents both.
   */

  var card = document.getElementById('meet-room-card');
  if (!card) return;

  var Meet = window.HimsMeetPeer;
  var csrf = document.body.dataset.csrfToken;
  var createBtn = document.getElementById('btn-create-meeting');
  var linkRow = document.getElementById('meet-link-row');
  var linkInput = document.getElementById('meet-link');
  var copyBtn = document.getElementById('btn-copy-meeting');
  var admitBtn = document.getElementById('btn-admit-patient');
  var muteBtn = document.getElementById('btn-mute-meeting');
  var statusEl = document.getElementById('meet-room-status');
  var stage = document.getElementById('meet-room-stage');
  var localVideo = document.getElementById('meet-local');
  var remoteVideo = document.getElementById('meet-remote');

  var open = false;
  var iceServers = [];
  var localStream = null;
  var remoteStream = null;
  var peer = null;
  var guest = '';        // patient currently at the door or in the call
  var peerGuest = '';    // patient the peer connection belongs to
  var after = 0;
  var connected = false;
  var autoPaused = false;
  var sendChain = Promise.resolve();

  function call(action, extra) {
    return Meet.post('/api/meet/room.php', Object.assign({ action: action, csrf_token: csrf }, extra || {}));
  }

  function send(to, type, data) {
    sendChain = sendChain.then(function () {
      return call('signal', { guest: to, type: type, payload: JSON.stringify(data) });
    }).catch(function () { /* the connection state will show any real failure */ });
  }

  function say(text) { statusEl.textContent = text; }

  function assistantState() {
    var state = window.HimsRecorder.state();
    return state === 'listening' || state === 'paused' ? state : 'off';
  }

  function dropPeer() {
    if (peer) peer.close();
    peer = null;
    peerGuest = '';
    remoteStream = null;
    remoteVideo.srcObject = null;
    connected = false;
    muteBtn.hidden = true;
    // Nobody to listen to: pause until the patient is back.
    if (window.HimsRecorder.state() === 'listening') {
      autoPaused = true;
      window.HimsRecorder.pause();
    }
  }

  function onConnected() {
    connected = true;
    muteBtn.hidden = false;
    say('Patient connected. The AI assistant is documenting the call.');
    var recorder = window.HimsRecorder;
    recorder.setPatientAudio(remoteStream); // no-op until a recording exists
    if (recorder.state() === 'ready') {
      recorder.start();
    } else if (autoPaused) {
      autoPaused = false;
      recorder.resume();
    }
    send(peerGuest, 'state', assistantState());
  }

  function startPeer(to) {
    dropPeer();
    peerGuest = to;
    var current = Meet.createPeer({
      iceServers: iceServers,
      localStream: localStream,
      send: function (type, data) { send(to, type, data); },
      onRemote: function (remote) {
        remoteStream = remote;
        remoteVideo.srcObject = remote;
      },
      onState: function (state) {
        if (current !== peer) return;
        if (state === 'connected') onConnected();
        if (state === 'disconnected' || state === 'failed') {
          say(state === 'failed'
            ? 'Could not connect to the patient. Ask them to open the link again.'
            : 'Connection interrupted, trying again…');
          if (connected) {
            connected = false;
            if (window.HimsRecorder.state() === 'listening') {
              autoPaused = true;
              window.HimsRecorder.pause();
            }
          }
        }
      },
    });
    peer = current;
    peer.offer();
  }

  function poll() {
    if (!open) return;
    call('poll', { after: after }).then(function (res) {
      if (!open) return;
      if (!res.success) { closeRoom(res.error); return; }
      if (res.guest && res.guest !== guest) after = 0;
      if (res.guest) guest = res.guest;
      if (peerGuest && res.guest && res.guest !== peerGuest) dropPeer(); // patient rejoined
      if (!res.guest && peerGuest) {
        dropPeer();
        say('The patient left. They can rejoin with the same link.');
      }
      var waiting = !!res.guest && !res.admitted;
      admitBtn.hidden = !waiting;
      if (waiting) say('The patient is waiting to join.');
      res.signals.forEach(function (s) {
        after = Number(s.id);
        if (peer && res.guest === peerGuest) peer.handle(s.type, JSON.parse(s.payload));
      });
    }).catch(function () { /* offline for a moment: keep polling */ })
      .then(function () { setTimeout(poll, 1000); });
  }

  function closeRoom(message) {
    open = false;
    dropPeer();
    if (localStream) localStream.getTracks().forEach(function (t) { t.stop(); });
    localStream = null;
    localVideo.srcObject = null;
    guest = '';
    after = 0;
    autoPaused = false;
    stage.hidden = linkRow.hidden = admitBtn.hidden = true;
    createBtn.hidden = false;
    createBtn.disabled = false;
    say(message);
  }

  createBtn.addEventListener('click', function () {
    createBtn.disabled = true;
    say('Allow access to your microphone and camera…');
    Meet.getMedia().then(function (media) {
      localStream = media;
      localVideo.srcObject = media;
      return call('open').then(function (res) {
        if (!res.success) { closeRoom(res.error); return; }
        open = true;
        iceServers = res.iceServers;
        linkInput.value = res.url;
        linkRow.hidden = stage.hidden = false;
        createBtn.hidden = true;
        say('Send this link to the patient. They will appear here when they join.');
        poll();
      });
    }).catch(function () {
      closeRoom('Could not start the meeting. Check microphone permission and try again.');
    });
  });

  copyBtn.addEventListener('click', function () {
    linkInput.select();
    navigator.clipboard.writeText(linkInput.value).then(function () {
      copyBtn.textContent = 'Copied';
      setTimeout(function () { copyBtn.textContent = 'Copy'; }, 1500);
    });
  });

  admitBtn.addEventListener('click', function () {
    var to = guest;
    admitBtn.hidden = true;
    say('Connecting…');
    call('admit', { guest: to }).then(function (res) {
      if (res.success && open) startPeer(to);
      else if (!res.success) say(res.error);
    });
  });

  muteBtn.addEventListener('click', function () {
    var track = localStream && localStream.getAudioTracks()[0];
    if (!track) return;
    track.enabled = !track.enabled; // silences both the call and the assistant
    muteBtn.textContent = track.enabled ? 'Mute my microphone' : 'Unmute my microphone';
  });

  // Stopping the recording ends the consultation; pausing is shown to the patient.
  document.addEventListener('hims:recording', function (e) {
    if (!open) return;
    if (e.detail === 'processing') {
      var to = peerGuest;
      open = false;
      if (to) send(to, 'bye', '');
      // Give the patient's page a moment to receive "bye" before the room closes.
      sendChain.then(function () {
        setTimeout(function () { call('end'); }, 3000);
      });
      closeRoom('Meeting ended. The assistant is preparing the consultation notes.');
    } else if (peerGuest) {
      send(peerGuest, 'state', assistantState());
    }
  });

  window.HimsRoom = {
    localStream: function () { return localStream; },
    patientStream: function () { return connected ? remoteStream : null; },
  };
})();
