$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Speech
$tourRoot = Split-Path $PSScriptRoot -Parent
$tourOutput = Join-Path $tourRoot 'tmp/voiced-tour'
New-Item -ItemType Directory -Force -Path $tourOutput | Out-Null
$tourSegments = Get-Content (Join-Path $PSScriptRoot 'product-tour-narration.json') -Raw | ConvertFrom-Json
$tourSegments | ConvertTo-Json | Set-Content -Encoding utf8 (Join-Path $tourOutput 'segments.json')
for ($tourIndex=0; $tourIndex -lt $tourSegments.Count; $tourIndex++) {
    $tourSynth = New-Object System.Speech.Synthesis.SpeechSynthesizer
    try {
        $tourSynth.SelectVoice('Microsoft Zira Desktop')
        $tourSynth.SetOutputToWaveFile((Join-Path $tourOutput ('voice-'+$tourIndex+'.wav')))
        $tourSpeech = [System.Security.SecurityElement]::Escape($tourSegments[$tourIndex])
        $tourSynth.SpeakSsml('<speak version="1.0" xmlns="http://www.w3.org/2001/10/synthesis" xml:lang="en-US"><prosody rate="+2%" volume="85">'+$tourSpeech+'</prosody></speak>')
    } finally { $tourSynth.Dispose() }
}
