#!/usr/bin/env python3
"""Featured images for Sahabat Bumil article drafts, made with Dreamina.

Runs on the admin's Mac (launchd, Monday and Thursday mornings), because the
Dreamina sign-in lives in this Mac's Keychain. For each "pending review" draft
in the Tips Ibu Hamil category that has no featured image yet:

  1. build the prompt: house style + the draft's scene (image_prompt written by
     the scheduled drafting task) + fixed modesty rules;
  2. generate one 16:9 image on the "Sahabat Bumil - Gambar Artikel" canvas;
  3. convert it to JPEG, upload it over SSH and set it as the featured image
     (tools/wp_article_images.php).

The admin still reviews the image before publishing. Nothing is published here.

Regenerate one draft's image (replaces its featured image):
  python3 article_images.py --post 17123 [--scene "..."]
"""
import argparse
import fcntl
import json
import os
import pathlib
import shlex
import subprocess
import sys
import tempfile
import time

HOME = pathlib.Path.home()
DREAMINA = str(HOME / ".local/bin/dreamina-canvas")
PROJECT_ID = os.environ.get("SB_DREAMINA_PROJECT_ID", "e95ac4d5-fd75-45f4-95c6-ec4fce5d560e")
MODEL = os.environ.get("SB_DREAMINA_MODEL", "seedream_5.5")
SSH_HOST = os.environ.get("SB_SSH_HOST", "aqiqahon")
REMOTE_TOOL = pathlib.Path(__file__).with_name("wp_article_images.php")
REMOTE_DIR = "/home/sahaba89/sahabat_bumil_private/tmp"
STATE_DIR = HOME / "Library/Application Support/SahabatBumil"
STATE_FILE = STATE_DIR / "article-images-state.json"

STYLE = ("Photorealistic lifestyle photograph, natural soft daylight, shallow depth of field, warm and calm "
         "atmosphere, realistic skin and fabric textures, shot on a professional camera. Not an illustration, "
         "not a cartoon, not a 3D render.")
NO_FACE = ("No face is shown: frame the person from the shoulders or chest down, from behind, or with the head "
           "out of frame, and focus on hands, belly, posture and the activity. No identifiable face.")
MODESTY = ("Modest Islamic dress is mandatory: every woman or girl wears a long, wide syar'i khimar in a soft "
           "muted colour, a large cape-like veil that covers her hair, neck and both shoulders, drapes "
           "symmetrically down the front and fully covers her entire chest and upper arms; it is not a "
           "side-draped shawl. Under it she wears a loose, long-sleeved, ankle-length, non-transparent abaya. "
           "No skin is visible except hands, and clothing does not show body contours. Any man is "
           "fully and loosely dressed. Babies are dressed or wrapped. No nudity, no exposed belly, no medical "
           "procedures, no blood. No text, no letters, no logos.")
FALLBACK_SCENE = "A pregnant Muslim mother in a calm, cozy home setting, in a scene about: {title}."


def log(msg):
    print(time.strftime("%Y-%m-%d %H:%M:%S"), msg, flush=True)


def notify(msg):
    subprocess.run(["/usr/bin/osascript", "-e", f'display notification "{msg}" with title "Sahabat Bumil"'],
                   capture_output=True)


def run_json(cmd, stdin=None, timeout=900):
    res = subprocess.run(cmd, stdin=stdin, capture_output=True, text=True, timeout=timeout)
    out = res.stdout.strip().splitlines()
    try:
        data = json.loads(out[-1]) if out else {}
    except json.JSONDecodeError:
        data = {}
    if not data:
        data = {"ok": False, "error": (res.stderr or res.stdout).strip()[-500:], "exit": res.returncode}
    return data


def remote(*args):
    with open(REMOTE_TOOL, "rb") as f:
        # ssh joins its arguments into one remote shell command, so quote each one.
        command = "php -- " + " ".join(shlex.quote(str(a)) for a in args)
        return run_json(["ssh", "-o", "BatchMode=yes", "-o", "ConnectTimeout=20", SSH_HOST, command],
                        stdin=f, timeout=300)


def dreamina(*args, timeout=900):
    return run_json([DREAMINA, *args, "--non-interactive", "--format", "json"], timeout=timeout)


def load_state():
    try:
        return json.loads(STATE_FILE.read_text())
    except (OSError, json.JSONDecodeError):
        return {}


def save_state(state):
    STATE_FILE.write_text(json.dumps(state, indent=2))


def submit(item):
    scene = item["prompt"].strip() or FALLBACK_SCENE.format(title=item["title"])
    prompt = f"{STYLE} {scene} {NO_FACE} {MODESTY}"
    res = dreamina("node", "create", "image", "--project-id", PROJECT_ID, "--mode", "t2i", "--model", MODEL,
                   "--ratio", "16:9", "--resolution", "1.5K", "--count", "1",
                   "--title", f"{item['title'][:70]} (#{item['id']})", "--prompt", prompt, "--run")
    data = res.get("data") or {}
    if not res.get("ok"):
        return None, f"create failed: {json.dumps(res.get('error', res))[:300]}"
    if (data.get("quote") or {}).get("confirmationRequired"):
        return None, "needs credit approval in Dreamina; not submitted"
    sub = data.get("submission") or {}
    if sub.get("state") != "accepted" or not sub.get("submitId"):
        return None, f"not accepted: {json.dumps(sub)[:300]}"
    return {"submitId": sub["submitId"], "nodeId": (data.get("node") or {}).get("nodeId")}, None


def process(item, state, workdir, replace=False):
    key = str(item["id"])
    job = state.get(key)
    if not job:
        job, err = submit(item)
        if err:
            return err
        state[key] = job
        save_state(state)
        log(f"#{key} submitted {job['submitId']}")

    res = dreamina("operation", "wait", job["submitId"], "--project-id", PROJECT_ID, timeout=1200)
    data = res.get("data") or {}
    if not res.get("ok") or data.get("state") != "succeeded":
        if data.get("state") in ("failed", "cancelled", "rejected"):
            state.pop(key, None)
            save_state(state)
            remote("fail", key)
            return f"generation {data.get('state')}: {json.dumps(res)[:300]}"
        return f"still running or unknown, will resume next run: {json.dumps(res)[:300]}"

    resource_id = data["resources"][0]["resourceId"]
    png = workdir / f"{key}.png"
    jpg = workdir / f"sb-{key}.jpg"
    dl = dreamina("resource", "download", resource_id, "--project-id", PROJECT_ID, "--output", str(png))
    if not dl.get("ok"):
        return f"download failed: {json.dumps(dl)[:300]}"
    subprocess.run(["/usr/bin/sips", "-Z", "1600", "-s", "format", "jpeg", "-s", "formatOptions", "85",
                    str(png), "--out", str(jpg)], check=True, capture_output=True)

    remote_file = f"{REMOTE_DIR}/sb-{key}.jpg"
    with open(jpg, "rb") as f:
        up = subprocess.run(["ssh", "-o", "BatchMode=yes", SSH_HOST,
                             f"umask 077; mkdir -p {REMOTE_DIR} && cat > {remote_file}"], stdin=f, capture_output=True)
    if up.returncode != 0:
        return f"upload failed: {up.stderr.decode()[-300:]}"
    att = remote("attach", key, remote_file, item["title"], *(["replace"] if replace else []))
    if not att.get("ok"):
        return f"attach failed: {att.get('error')}"
    state.pop(key, None)
    save_state(state)
    log(f"#{key} image attached: {att.get('url')}")
    return None


def main():
    parser = argparse.ArgumentParser(description=__doc__.splitlines()[0])
    parser.add_argument("--post", type=int, help="regenerate the image of this draft, replacing its current one")
    parser.add_argument("--scene", help="with --post: scene to use instead of the draft's image_prompt")
    args = parser.parse_args()

    STATE_DIR.mkdir(parents=True, exist_ok=True)
    lock = open(STATE_DIR / "article-images.lock", "w")
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
    except BlockingIOError:
        log("another run is in progress")
        return 0

    listing = remote("get", args.post) if args.post else remote("list")
    if not listing.get("ok"):
        log(f"cannot list drafts: {listing.get('error')}")
        # Runs every 30 minutes; a laptop offline now and then is not worth a notification.
        if args.post:
            notify("Gambar artikel gagal: server tidak terjangkau atau draf tidak ditemukan.")
        return 1
    items = listing["items"]
    if args.scene:
        for item in items:
            item["prompt"] = args.scene
    if not items:
        return 0

    state = load_state()
    done, failed = 0, 0
    with tempfile.TemporaryDirectory() as tmp:
        for item in items:
            err = process(item, state, pathlib.Path(tmp), replace=bool(args.post) or bool(item.get("replace")))
            if err:
                failed += 1
                log(f"#{item['id']} {err}")
            else:
                done += 1
    if done:
        notify(f"{done} gambar artikel siap ditinjau di web admin Sahabat Bumil.")
    if failed:
        notify(f"{failed} gambar artikel belum berhasil. Lihat log.")
    return 1 if failed and not done else 0


if __name__ == "__main__":
    sys.exit(main())
