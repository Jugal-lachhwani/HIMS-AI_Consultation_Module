"""
pipeline/openai_stt.py — Speech-to-Text on OpenAI (STT_PROVIDER=openai).

OpenAISTT transcribes a whole recording in one request. OpenAILiveSTT has the same
interface as SarvamStreamingSTT: it cuts the live audio at pauses and transcribes
each piece as soon as it is complete.
"""
from __future__ import annotations

import asyncio
import contextlib
import logging
from typing import Awaitable, Callable

import httpx

try:
    import audioop  # Python <= 3.12
except ModuleNotFoundError:
    import audioop_lts as audioop  # type: ignore[no-redef]  # Python 3.13+

from .stt import _compress_to_mp3, _wrap_pcm_in_wav

logger = logging.getLogger(__name__)

OPENAI_URL = "https://api.openai.com/v1/audio/transcriptions"
MODEL = "gpt-4o-transcribe"
# Live speech is translated straight to English; only whisper-1 supports this.
TRANSLATE_URL = "https://api.openai.com/v1/audio/translations"
TRANSLATE_MODEL = "whisper-1"
MIN_SECONDS = 3.0
MAX_SECONDS = 10.0  # cut here even if the speaker has not paused
QUIET_SECONDS = 0.5
QUIET_RMS = 250     # PCM16 loudness below this counts as silence


class OpenAISTT:
    url = OPENAI_URL
    model = MODEL

    def __init__(self, api_key: str, language: str, sample_rate: int) -> None:
        if not api_key:
            raise ValueError("OPENAI_API_KEY is not set. Cannot use OpenAISTT.")
        # "hi-IN" -> "hi"; "unknown" lets the model detect the language.
        self.language = "" if language == "unknown" else language.split("-")[0]
        self.sample_rate = sample_rate
        self._client = httpx.AsyncClient(timeout=90.0, headers={"Authorization": f"Bearer {api_key}"})

    async def transcribe(self, pcm_bytes: bytes) -> str:
        """Transcribe mono PCM16 audio. Raises RuntimeError if the request fails."""
        if not pcm_bytes:
            return ""
        wav_bytes = _wrap_pcm_in_wav(pcm_bytes, self.sample_rate, 1, 16)
        mp3_bytes = await _compress_to_mp3(wav_bytes)
        file = ("audio.mp3", mp3_bytes, "audio/mpeg") if mp3_bytes else ("audio.wav", wav_bytes, "audio/wav")
        data = {"model": self.model}
        if self.language:
            data["language"] = self.language
        # Dropped connections are common on slow networks, so try up to 4 times.
        for attempt in range(1, 5):
            try:
                response = await self._client.post(self.url, files={"file": file}, data=data)
                response.raise_for_status()
                break
            except httpx.HTTPStatusError as exc:
                raise RuntimeError(
                    f"OpenAI transcription failed ({exc.response.status_code}): {exc.response.text[:200]}"
                ) from exc
            except httpx.HTTPError as exc:
                logger.warning("OpenAI transcription attempt %d failed: %s", attempt, type(exc).__name__)
                if attempt == 4:
                    raise RuntimeError(f"Could not reach OpenAI: {type(exc).__name__}") from exc
                await asyncio.sleep(1)
        return (response.json().get("text") or "").strip()

    async def close(self) -> None:
        await self._client.aclose()


class OpenAILiveSTT(OpenAISTT):
    url = TRANSLATE_URL
    model = TRANSLATE_MODEL

    def __init__(
        self,
        api_key: str,
        language: str,
        sample_rate: int,
        speaker: str = "",
        segments: list[str] | None = None,
    ) -> None:
        super().__init__(api_key, language, sample_rate)
        self.language = ""  # the translation endpoint takes no language
        self.speaker = speaker
        self._segments: list[str] = [] if segments is None else segments
        self._audio = bytearray()
        self._voiced = False
        self._quiet = 0.0
        self._queue: asyncio.Queue[bytes] = asyncio.Queue()
        self._worker: asyncio.Task | None = None
        self._on_transcript: Callable[[], Awaitable[None]] | None = None

    async def connect(self, on_transcript: Callable[[], Awaitable[None]] | None = None) -> None:
        self._on_transcript = on_transcript
        self._worker = asyncio.create_task(self._work())

    async def send_audio(self, pcm_bytes: bytes) -> None:
        if not pcm_bytes:
            return
        self._audio.extend(pcm_bytes)
        duration = len(pcm_bytes) / (self.sample_rate * 2)
        if audioop.rms(pcm_bytes, 2) < QUIET_RMS:
            self._quiet += duration
        else:
            self._quiet = 0.0
            self._voiced = True
        length = len(self._audio) / (self.sample_rate * 2)
        if length >= MAX_SECONDS or (length >= MIN_SECONDS and self._quiet >= QUIET_SECONDS):
            self._cut()

    def _cut(self) -> None:
        # Silent pieces are dropped: the model can invent text for them.
        if self._voiced:
            self._queue.put_nowait(bytes(self._audio))
        self._audio.clear()
        self._voiced = False
        self._quiet = 0.0

    async def _work(self) -> None:
        """Transcribe pieces one at a time so the text stays in order."""
        while True:
            piece = await self._queue.get()
            try:
                text = await self.transcribe(piece)
                if text:
                    self._segments.append(f"{self.speaker}: {text}" if self.speaker else text)
                    if self._on_transcript is not None:
                        await self._on_transcript()
            except Exception as exc:
                logger.warning("OpenAILiveSTT: %s", exc)
            finally:
                self._queue.task_done()

    @property
    def pending_transcript(self) -> str:
        return ("\n" if self.speaker else " ").join(self._segments)

    def take_transcript(self) -> str:
        transcript = self.pending_transcript
        self._segments.clear()
        return transcript

    async def finish(self, timeout: float = 30.0) -> None:
        self._cut()
        with contextlib.suppress(asyncio.TimeoutError):
            await asyncio.wait_for(self._queue.join(), timeout)

    async def close(self) -> None:
        if self._worker is not None:
            self._worker.cancel()
            self._worker = None
        await super().close()
