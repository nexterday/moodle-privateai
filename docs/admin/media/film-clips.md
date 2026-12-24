<!--
This file is part of Moodle - https://moodle.org/
@copyright  2026 Nexterday {@link https://github.com/Nexterday}
@author     Nexterday
@license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
-->

# Film clips

Scenes of a video can show a silent clip of a few seconds. An open video model in
[ComfyUI](https://github.com/comfyanonymous/ComfyUI) makes it. This is optional and needs a graphics card. Plan 8 GB of its memory for the smallest model, more for the others, and
several minutes per clip.

1. Install a recent ComfyUI on a machine in your network and start it with `--listen` and the address of that machine.
2. Put the files of one model into the folders below `models`. Their sources are named in the video examples of ComfyUI.
3. Open **Connections > Media workers**, choose **Add media worker** and the type **ComfyUI for short film clips**. Enter the
   address, for example `http://10.0.0.5:8188`, and choose the model.
4. Save. Private AI asks ComfyUI for the files and names those that are missing. No clip is made.
5. Update the engine if the health check says that the video worker is too old.

| Model | Folder | File |
|---|---|---|
| Wan 2.1, 1.3 billion parameters | `diffusion_models` | `wan2.1_t2v_1.3B_fp16.safetensors` |
| | `text_encoders` | `umt5_xxl_fp8_e4m3fn_scaled.safetensors` |
| | `vae` | `wan_2.1_vae.safetensors` |
| Wan 2.2, 5 billion parameters | `diffusion_models` | `wan2.2_ti2v_5B_fp16.safetensors` |
| | `text_encoders` | `umt5_xxl_fp8_e4m3fn_scaled.safetensors` |
| | `vae` | `wan2.2_vae.safetensors` |
| LTX-Video 2B 0.9.5 | `checkpoints` | `ltx-video-2b-v0.9.5.safetensors` |
| | `text_encoders` | `t5xxl_fp16.safetensors` |

- Read the licence of a model before you use it. They differ, also in what they allow for commercial schools.
- **ComfyUI has no login.** Let only the Moodle server reach its port, with a firewall or a web server in front that asks for a key.
- ComfyUI gets a description of the clip in English and nothing about the teacher, the learners or the course.
- It keeps every clip in its folder `output/privateai`. Moodle cannot delete files there, so empty the folder from time to time,
  for example every night.
- One clip of a video is made at a time, up to 10 per video. Moodle keeps clips that still fit when a video is made again. If
  ComfyUI is busy with other work, clips wait in its line for up to two days.
- Clips carry the words *Film clip made by AI* in the video.
