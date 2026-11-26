(function () {
  'use strict';

  /** Shared by the doctor's workspace and the patient's join page. */

  function post(url, fields) {
    return fetch(url, { method: 'POST', body: new URLSearchParams(fields), credentials: 'same-origin' })
      .then(function (res) { return res.json(); });
  }

  /** Camera and microphone; falls back to microphone only. */
  function getMedia() {
    var audio = { echoCancellation: true, noiseSuppression: true, channelCount: 1 };
    return navigator.mediaDevices.getUserMedia({ audio: audio, video: { width: 640, height: 480 } })
      .catch(function () { return navigator.mediaDevices.getUserMedia({ audio: audio }); });
  }

  /**
   * One WebRTC connection. `send(type, data)` delivers a signal to the other side;
   * pass signals received from it to handle().
   */
  function createPeer(options) {
    var pc = new RTCPeerConnection({ iceServers: options.iceServers });
    var pendingIce = [];
    var remote = new MediaStream();
    var chain = Promise.resolve(); // signals must be applied in order

    options.localStream.getTracks().forEach(function (t) { pc.addTrack(t, options.localStream); });
    pc.onicecandidate = function (e) { if (e.candidate) options.send('ice', e.candidate.toJSON()); };
    pc.ontrack = function (e) {
      remote.addTrack(e.track);
      options.onRemote(remote);
    };
    pc.onconnectionstatechange = function () { options.onState(pc.connectionState); };

    function applyDescription(description) {
      return pc.setRemoteDescription(description).then(function () {
        pendingIce.splice(0).forEach(function (c) { pc.addIceCandidate(c); });
      });
    }

    return {
      offer: function () {
        return pc.createOffer().then(function (o) {
          return pc.setLocalDescription(o).then(function () { options.send('offer', o); });
        });
      },
      handle: function (type, data) {
        chain = chain.then(function () {
          if (type === 'offer') {
            return applyDescription(data)
              .then(function () { return pc.createAnswer(); })
              .then(function (a) {
                return pc.setLocalDescription(a).then(function () { options.send('answer', a); });
              });
          }
          if (type === 'answer') return applyDescription(data);
          if (type === 'ice') {
            if (pc.remoteDescription) return pc.addIceCandidate(data);
            pendingIce.push(data);
          }
        }).catch(function (e) { console.error('Meeting signal failed:', type, e); });
      },
      close: function () {
        pc.onconnectionstatechange = null;
        pc.close();
      },
    };
  }

  window.HimsMeetPeer = { post: post, getMedia: getMedia, createPeer: createPeer };
})();
