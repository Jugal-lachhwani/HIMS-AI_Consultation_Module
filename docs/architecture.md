# Architecture

HIMS AI is two independent services that talk over a WebSocket:

| Service | Stack | Owns |
|---|---|---|
| **Clinical workspace** (repo root) | PHP 8, SQLite, vanilla JS, Tailwind | Accounts, patients, visits, saved notes, every screen, print/PDF/email |
| **AI backend** (`AI_backend/`) | Python 3.11+, FastAPI, Pydantic | Audio chunking, speech-to-text, LLM structuring and extraction |

The browser connects **directly** to the AI backend over WebSocket
(`web/public/assets/js/ws-stream-client.js`). PHP never calls the AI backend, and the
AI backend never reads or writes the database. PHP owns all persistence; Python is pure request/response
over the socket. That boundary keeps the model layer swappable and the record system simple.

```mermaid
flowchart LR
    subgraph Browser
        UI[Consultation workspace]
    end
    subgraph PHP["PHP workspace (EHR)"]
        AUTH[Auth + roles]
        DB[(SQLite<br/>patients, visits,<br/>notes)]
        PDF[Print / PDF / Email]
    end
    subgraph AI["AI backend (FastAPI)"]
        WS1["/ws/stream"]
        STT[Sarvam STT]
        LLM[LLM client<br/>Gemini / OpenAI / Groq / NVIDIA / Ollama]
    end
    UI -- HTTP --> PHP
    PHP --- DB
    UI == "WebSocket: PCM audio / control frames" ==> WS1
    WS1 --> STT --> LLM
    LLM -. "interim + final JSON" .-> UI
```

## Streaming consultation pipeline

A consultation is processed **while it is happening**, not after the recording ends.

```mermaid
sequenceDiagram
    participant B as Browser
    participant S as Session (/ws/stream)
    participant T as Sarvam STT
    participant L as LLM
    B->>S: binary PCM frames (mic, tab audio or uploaded file)
    loop every CHUNK_SECONDS (default 120s, 10s overlap)
        S->>T: take utterances received so far
        T-->>S: raw transcript (any language)
        S->>L: translate + structure into English Doctor/Patient turns
        L-->>S: new turns
        S->>L: chunk 1: full extraction / later: delta update
        L-->>S: patch + per-section confidence
        S-->>B: interim {state, transcript_turns}
    end
    B->>S: {"type":"end"}
    S->>S: flush last utterance, validate against ClinicalExtraction
    S->>L: drug-interaction check on final medication list
    S-->>B: final {validated note, interactions}
```

Design decisions worth knowing:

- **Two STT paths.** Live microphone audio uses a persistent Sarvam *streaming* connection (it can only run at
  real-time pace). Uploaded recordings arrive far faster than real time, so they use the *batch* REST adapter,
  which splits long chunks into sub-25-second segments.
- **Translation is an LLM step, not an STT step.** STT returns whatever language was spoken (Hindi, Gujarati,
  English...). The structuring prompt translates to English, so clinical extraction always sees clean English.
  Changing `SARVAM_LANGUAGE` is the only change needed to support another language.
- **Delta extraction.** Chunk 1 produces the full 11-section note. Later chunks return only what is new or changed,
  together with the model's own confidence in each changed section, which keeps prompts small and latency flat.
- **Overlap.** The last `OVERLAP_SECONDS` of audio are replayed at the start of the next chunk so words are not cut
  at boundaries; the transcript prompt is given the turns so far so overlap is not duplicated.
- **Ordered processing, decoupled ingestion.** Audio ingestion and chunk processing run as two async tasks joined by
  a queue, so a slow LLM call never blocks incoming audio. Chunks are processed strictly one at a time because each
  delta depends on the previous merged state.
- **Provenance.** `MedicalState` records which chunks contributed each field and keeps short transcript evidence.
- **Observability.** Every run writes its per-chunk transcript, raw LLM output, patch and merged state to a run
  directory (`AI_backend/.results/<run_id>/`), so any odd extraction can be replayed.

## Data model (SQLite, created automatically by `web/includes/core/db.php`)

```mermaid
erDiagram
    doctors ||--o{ visits : conducts
    patients ||--o{ visits : has
    visits ||--o| consultations : "saved note (JSON)"
```

`consultations.data` stores the same JSON shape the AI backend emits, so a note restores into the UI exactly as it was
generated and edited.

## Security notes

- Passwords hashed with `password_hash`; CSRF tokens on state-changing requests; role re-checked from the database on
  every admin request, so a demotion applies immediately.
- Saving a consultation always targets the *session's* visit, never a client-supplied ID.
- Server-side PDF rendering authenticates its one internal request with a short-lived HMAC token scoped to a single visit.
- Secrets (`.env`, `web/config/smtp-config.php`) and the database are git-ignored.
- Single-clinic assumption: any signed-in doctor can open any patient. Roles split admin from doctor, not data by doctor.
