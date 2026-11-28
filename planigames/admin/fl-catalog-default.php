<?php
// FRONTLINERS – mitgelieferter Katalog (aus dem FRONTLINERS-Dashboard: INBOX → EXPORT FOR THE WEBSITE).
// Stand: Version 0.7.3, erstellt 2026-11-28. Nach einem Spiel-Update den neuen Katalog im Admin hochladen
// (Spielbetrieb → FRONTLINERS → Katalog) – der hochgeladene hat Vorrang. Als PHP-Datei nicht von außen lesbar.
if (!function_exists("pg_h")) { http_response_code(404); exit; }
return json_decode(<<<'JSON'
{
    "game": "FRONTLINERS",
    "version": "0.7.3",
    "made": "2026-11-28T20:20:19.269Z",
    "titles": [
        {
            "id": "RECRUIT",
            "name": "RECRUIT"
        },
        {
            "id": "PRIVATE",
            "name": "PRIVATE"
        },
        {
            "id": "CORPORAL",
            "name": "CORPORAL"
        },
        {
            "id": "SERGEANT",
            "name": "SERGEANT"
        },
        {
            "id": "LIEUTENANT",
            "name": "LIEUTENANT"
        },
        {
            "id": "CAPTAIN",
            "name": "CAPTAIN"
        },
        {
            "id": "MAJOR",
            "name": "MAJOR"
        },
        {
            "id": "COLONEL",
            "name": "COLONEL"
        },
        {
            "id": "GENERAL",
            "name": "GENERAL"
        },
        {
            "id": "FOUNDER",
            "name": "FOUNDER"
        },
        {
            "id": "VETERAN",
            "name": "VETERAN"
        },
        {
            "id": "BROTHERS IN ARMS",
            "name": "BROTHERS IN ARMS"
        },
        {
            "id": "PARATROOPER",
            "name": "PARATROOPER"
        },
        {
            "id": "HEADHUNTER",
            "name": "HEADHUNTER"
        },
        {
            "id": "SAND_RAT",
            "name": "SAND RAT"
        },
        {
            "id": "DUNE_WALKER",
            "name": "DUNE WALKER"
        },
        {
            "id": "ROOFTOP_KING",
            "name": "ROOFTOP KING"
        },
        {
            "id": "SHARPSHOOTER",
            "name": "SHARPSHOOTER"
        },
        {
            "id": "BREACHER",
            "name": "BREACHER"
        },
        {
            "id": "NIGHT_OWL",
            "name": "NIGHT OWL"
        },
        {
            "id": "GHOST",
            "name": "GHOST"
        },
        {
            "id": "STORM_CHASER",
            "name": "STORM CHASER"
        },
        {
            "id": "DEMOLITION_EXPERT",
            "name": "DEMOLITION EXPERT"
        },
        {
            "id": "WARLORD",
            "name": "WARLORD"
        },
        {
            "id": "ONE_MAN_ARMY",
            "name": "ONE MAN ARMY"
        },
        {
            "id": "APEX_PREDATOR",
            "name": "APEX PREDATOR"
        }
    ],
    "cards": [
        {
            "id": "atlas",
            "name": "ATLAS"
        },
        {
            "id": "phantom",
            "name": "PHANTOM"
        },
        {
            "id": "viper",
            "name": "VIPER"
        },
        {
            "id": "dunes",
            "name": "DUNES"
        },
        {
            "id": "outpost",
            "name": "OUTPOST"
        },
        {
            "id": "old_town",
            "name": "OLD TOWN"
        },
        {
            "id": "palms",
            "name": "PALMS"
        },
        {
            "id": "sunset_patrol",
            "name": "SUNSET PATROL"
        },
        {
            "id": "night_ops",
            "name": "NIGHT OPS"
        },
        {
            "id": "sandstorm",
            "name": "SANDSTORM"
        },
        {
            "id": "rooftops",
            "name": "ROOFTOPS"
        },
        {
            "id": "convoy",
            "name": "CONVOY"
        },
        {
            "id": "iron_fist",
            "name": "IRON FIST"
        },
        {
            "id": "bird_of_prey",
            "name": "BIRD OF PREY"
        },
        {
            "id": "demolition",
            "name": "DEMOLITION"
        },
        {
            "id": "gunmetal",
            "name": "GUNMETAL"
        },
        {
            "id": "golden_gun",
            "name": "GOLDEN GUN"
        },
        {
            "id": "warcats",
            "name": "FRONTLINERS"
        },
        {
            "id": "founder",
            "name": "FOUNDER"
        },
        {
            "id": "sharp_eye",
            "name": "SHARP EYE"
        },
        {
            "id": "field_medic",
            "name": "FIELD MEDIC"
        }
    ],
    "camos": [
        {
            "id": "woodland",
            "name": "WOODLAND"
        },
        {
            "id": "forest",
            "name": "FOREST"
        },
        {
            "id": "desert",
            "name": "DESERT"
        },
        {
            "id": "arid",
            "name": "ARID"
        },
        {
            "id": "urban",
            "name": "URBAN"
        },
        {
            "id": "night",
            "name": "NIGHT"
        },
        {
            "id": "arctic",
            "name": "ARCTIC"
        },
        {
            "id": "navy",
            "name": "NAVY"
        },
        {
            "id": "dig_forest",
            "name": "DIGITAL FOREST"
        },
        {
            "id": "dig_desert",
            "name": "DIGITAL DESERT"
        },
        {
            "id": "dig_urban",
            "name": "DIGITAL URBAN"
        },
        {
            "id": "dig_arctic",
            "name": "DIGITAL ARCTIC"
        },
        {
            "id": "carbon",
            "name": "CARBON"
        },
        {
            "id": "carbon_red",
            "name": "CARBON RED"
        },
        {
            "id": "steel",
            "name": "BRUSHED STEEL"
        },
        {
            "id": "gold",
            "name": "GOLD"
        },
        {
            "id": "skulls",
            "name": "SKULLS"
        },
        {
            "id": "blood",
            "name": "BLOOD"
        },
        {
            "id": "toxic",
            "name": "TOXIC"
        },
        {
            "id": "cyber",
            "name": "CYBER"
        },
        {
            "id": "blaze",
            "name": "BLAZE"
        },
        {
            "id": "inferno",
            "name": "INFERNO"
        },
        {
            "id": "thicket",
            "name": "THICKET"
        },
        {
            "id": "jungle_dig",
            "name": "JUNGLE DIGITAL"
        },
        {
            "id": "snow_dig",
            "name": "SNOW DIGITAL"
        },
        {
            "id": "obsidian",
            "name": "OBSIDIAN"
        },
        {
            "id": "dazzle",
            "name": "DAZZLE"
        },
        {
            "id": "hornet",
            "name": "HORNET"
        },
        {
            "id": "deep_sea",
            "name": "DEEP SEA"
        },
        {
            "id": "carbon_blue",
            "name": "CARBON BLUE"
        },
        {
            "id": "hazard",
            "name": "HAZARD"
        },
        {
            "id": "dark_skulls",
            "name": "DARK SKULLS"
        },
        {
            "id": "magma",
            "name": "MAGMA"
        },
        {
            "id": "nebula",
            "name": "NEBULA"
        }
    ],
    "uniforms": [
        {
            "id": "desert",
            "name": "DESERT"
        },
        {
            "id": "woodland",
            "name": "WOODLAND"
        },
        {
            "id": "jungle",
            "name": "JUNGLE"
        },
        {
            "id": "forest",
            "name": "FOREST"
        },
        {
            "id": "arid",
            "name": "ARID"
        },
        {
            "id": "stone",
            "name": "STONE"
        },
        {
            "id": "urban",
            "name": "URBAN"
        },
        {
            "id": "arctic",
            "name": "ARCTIC"
        },
        {
            "id": "winter",
            "name": "WINTER"
        },
        {
            "id": "navy",
            "name": "NAVY"
        },
        {
            "id": "dig_desert",
            "name": "DIGITAL DESERT"
        },
        {
            "id": "dig_woodland",
            "name": "DIGITAL WOODLAND"
        },
        {
            "id": "dig_urban",
            "name": "DIGITAL URBAN"
        },
        {
            "id": "dig_arctic",
            "name": "DIGITAL ARCTIC"
        }
    ],
    "vehicleCamos": [
        {
            "id": "standard",
            "name": "STANDARD ISSUE"
        },
        {
            "id": "sand",
            "name": "SAND"
        },
        {
            "id": "olive",
            "name": "OLIVE"
        },
        {
            "id": "mud",
            "name": "MUD"
        },
        {
            "id": "dark_olive",
            "name": "DARK OLIVE"
        },
        {
            "id": "gunmetal",
            "name": "GUNMETAL"
        },
        {
            "id": "desert_tiger",
            "name": "DESERT TIGER"
        },
        {
            "id": "woodland",
            "name": "WOODLAND"
        },
        {
            "id": "urban",
            "name": "URBAN"
        },
        {
            "id": "black_woodland",
            "name": "BLACK WOODLAND"
        },
        {
            "id": "arctic",
            "name": "ARCTIC"
        },
        {
            "id": "midnight",
            "name": "MIDNIGHT"
        },
        {
            "id": "rust",
            "name": "RUST"
        },
        {
            "id": "gold",
            "name": "GOLD"
        },
        {
            "id": "desert_night",
            "name": "DESERT NIGHT"
        },
        {
            "id": "ember",
            "name": "EMBER"
        }
    ],
    "weapons": [
        {
            "id": "ak12",
            "name": "AK-12"
        },
        {
            "id": "g17",
            "name": "G17"
        },
        {
            "id": "m4",
            "name": "M4A1"
        },
        {
            "id": "scar",
            "name": "SCAR-H"
        },
        {
            "id": "mp5",
            "name": "MP5"
        },
        {
            "id": "vector",
            "name": "Vector .45"
        },
        {
            "id": "sr308",
            "name": "SR-308"
        },
        {
            "id": "amr50",
            "name": "AMR-50"
        },
        {
            "id": "mosin",
            "name": "Mosin-Nagant"
        },
        {
            "id": "m870",
            "name": "M870"
        },
        {
            "id": "rpg7",
            "name": "RPG-7"
        },
        {
            "id": "gl40",
            "name": "GL-40"
        },
        {
            "id": "mp7",
            "name": "MP7"
        },
        {
            "id": "pdw50",
            "name": "PDW-50"
        },
        {
            "id": "mpx",
            "name": "MPX"
        },
        {
            "id": "g18",
            "name": "G18"
        },
        {
            "id": "m1911",
            "name": "M1911"
        },
        {
            "id": "de50",
            "name": "DE-50"
        },
        {
            "id": "mr22",
            "name": "MR22"
        },
        {
            "id": "sp60",
            "name": "SP60"
        },
        {
            "id": "x13",
            "name": "X13"
        },
        {
            "id": "ag14w",
            "name": "AG14W"
        },
        {
            "id": "hvg7",
            "name": "HVG7"
        },
        {
            "id": "mak12",
            "name": "MAK12"
        },
        {
            "id": "rc425",
            "name": "RC425"
        }
    ],
    "attachments": [
        {
            "id": "reddot",
            "name": "Red Dot Sight"
        },
        {
            "id": "cobra",
            "name": "Cobra Sight"
        },
        {
            "id": "holo",
            "name": "Holographic Sight"
        },
        {
            "id": "x3",
            "name": "3x Optic"
        },
        {
            "id": "x4",
            "name": "4x Combat Optic"
        },
        {
            "id": "x6",
            "name": "6x Scope"
        },
        {
            "id": "x8",
            "name": "8x Scope"
        },
        {
            "id": "suppressor",
            "name": "Suppressor"
        },
        {
            "id": "compensator",
            "name": "Compensator"
        },
        {
            "id": "flashhider",
            "name": "Flash Hider"
        },
        {
            "id": "vgrip",
            "name": "Vertical Grip"
        },
        {
            "id": "agrip",
            "name": "Angled Grip"
        },
        {
            "id": "bipod",
            "name": "Bipod"
        },
        {
            "id": "flashlight",
            "name": "Tactical Flashlight"
        },
        {
            "id": "laser",
            "name": "Laser Module"
        },
        {
            "id": "mrd",
            "name": "Mini Red Dot"
        },
        {
            "id": "lrscope",
            "name": "Long Range Scope"
        }
    ],
    "challengeStats": [
        {
            "id": "Kills",
            "name": "Eliminations",
            "de": "Gegner ausschalten"
        },
        {
            "id": "PrimaryKills",
            "name": "Eliminations with primary weapons",
            "de": "Gegner mit der Hauptwaffe ausschalten"
        },
        {
            "id": "Headshots",
            "name": "Headshot eliminations",
            "de": "Gegner per Kopfschuss ausschalten"
        },
        {
            "id": "Damage",
            "name": "Damage dealt",
            "de": "Schaden austeilen (Punkte)"
        },
        {
            "id": "Revives",
            "name": "Teammates revived",
            "de": "Mitspieler wiederbeleben"
        },
        {
            "id": "HotZoneMinutes",
            "name": "Minutes fought in the Hot Zone",
            "de": "Minuten in der Hot Zone kaempfen"
        },
        {
            "id": "Deploys",
            "name": "Deploys",
            "de": "Einsetzen (Spawns)"
        },
        {
            "id": "Matches",
            "name": "Matches played",
            "de": "Matches zu Ende spielen"
        },
        {
            "id": "Wins",
            "name": "Matches won",
            "de": "Matches gewinnen"
        },
        {
            "id": "PartyMatches",
            "name": "Matches played in a party",
            "de": "Matches in einer Party spielen"
        },
        {
            "id": "Earned",
            "name": "Money earned in matches ($)",
            "de": "Geld in Matches verdienen ($)"
        },
        {
            "id": "VehicleKills",
            "name": "Vehicles destroyed",
            "de": "Fahrzeuge zerstoeren"
        },
        {
            "id": "Level",
            "name": "Player level reached",
            "de": "Spieler-Level erreichen (zaehlt das Level selbst)"
        }
    ],
    "challengeIcons": [
        "AG14W",
        "AK12",
        "Ammo",
        "AmmoCrate",
        "AMR50",
        "Backpack",
        "Bandage",
        "Barrier",
        "Bell",
        "BldAll",
        "BldBuild",
        "BldClose",
        "BldCopy",
        "BldErase",
        "BldFlatten",
        "BldFocus",
        "BldFoliage",
        "BldFx",
        "BldGame",
        "BldGrid",
        "BldGround",
        "BldLightPoint",
        "BldLightRect",
        "BldLightSpot",
        "BldLower",
        "BldMouseLeft",
        "BldMouseRight",
        "BldMove",
        "BldPaint",
        "BldRaise",
        "BldRedo",
        "BldSearch",
        "BldSmooth",
        "BldStar",
        "BldStarFilled",
        "BldTrash",
        "BldTurn",
        "BldUndo",
        "Bomb",
        "Burst",
        "Cash",
        "Chat",
        "Check",
        "Chevron",
        "Clock",
        "Cmd_Artillery",
        "Cmd_Drone",
        "Cmd_Evacuate",
        "Cmd_Gunship",
        "Cmd_Missile",
        "Cmd_Smoke",
        "Cmd_Strafe",
        "Cmd_Supply",
        "Coin",
        "Crown",
        "DamageArc",
        "DE50",
        "Diamond",
        "Discord",
        "Dot",
        "Edit",
        "EmblemAtlas",
        "EmblemBlue",
        "EmblemGreen",
        "EmblemPhantom",
        "EmblemRed",
        "EmblemViper",
        "FreeKit",
        "Friends",
        "G17",
        "G18",
        "Gear",
        "Gem",
        "GL40",
        "GroupClassic",
        "GroupCommunity",
        "GroupLarge",
        "GroupParty",
        "Helmet",
        "Hex",
        "HitMarker",
        "HVG7",
        "Info",
        "LevelChevron",
        "Lock",
        "LRAF9",
        "M1911",
        "M4",
        "M870",
        "MAK12",
        "MedCrate",
        "Medical",
        "Medkit",
        "Mic",
        "ModeConquest",
        "ModeCTF",
        "ModeDomination",
        "ModeFFA",
        "ModeGunfight",
        "ModeGunGame",
        "ModeHardpoint",
        "ModeHotZone",
        "ModeInfected",
        "ModeKC",
        "ModeOITC",
        "ModePropHunt",
        "ModeRPG",
        "ModeScoutsman",
        "ModeSharpshooter",
        "ModeSnD",
        "ModeTDM",
        "Monitor",
        "MOSIN",
        "MP5",
        "MP7",
        "MPX",
        "MR22",
        "PDW50",
        "Pin",
        "Play",
        "Plus",
        "Power",
        "Rank",
        "RC425",
        "Repair",
        "RPG7",
        "Sandbags",
        "SCAR",
        "Shield",
        "Skull",
        "Sliders",
        "Sorry",
        "SP60",
        "Speaker",
        "SR308",
        "Tag",
        "Target",
        "ThumbUp",
        "TraumaBag",
        "VECTOR",
        "Veh_apc",
        "Veh_attackheli",
        "Veh_buggy",
        "Veh_heli",
        "Veh_lighttank",
        "Veh_littlebird",
        "Veh_spawntruck",
        "Veh_tank",
        "Veh_technical",
        "Veh_transport",
        "Vest",
        "Weather",
        "Weight",
        "X13"
    ],
    "challenges": [
        {
            "id": "D0",
            "period": "daily",
            "event": "",
            "text": "Get 10 Eliminations",
            "icon": "Skull",
            "stat": "Kills",
            "goal": 10,
            "xp": 250,
            "cash": 2500,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D1",
            "period": "daily",
            "event": "",
            "text": "Play 3 Matches",
            "icon": "Rank",
            "stat": "Matches",
            "goal": 3,
            "xp": 250,
            "cash": 2500,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D2",
            "period": "daily",
            "event": "",
            "text": "Deal 1,500 Damage",
            "icon": "Burst",
            "stat": "Damage",
            "goal": 1500,
            "xp": 250,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D3",
            "period": "daily",
            "event": "",
            "text": "Revive 3 Teammates",
            "icon": "Medical",
            "stat": "Revives",
            "goal": 3,
            "xp": 250,
            "cash": 2500,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D4",
            "period": "daily",
            "event": "",
            "text": "Fight in the Hot Zone for 5 Minutes",
            "icon": "Shield",
            "stat": "HotZoneMinutes",
            "goal": 5,
            "xp": 300,
            "cash": 3000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D5",
            "period": "daily",
            "event": "",
            "text": "Deploy 10 Times",
            "icon": "Helmet",
            "stat": "Deploys",
            "goal": 10,
            "xp": 200,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D6",
            "period": "daily",
            "event": "",
            "text": "Get 5 Headshots",
            "icon": "Target",
            "stat": "Headshots",
            "goal": 5,
            "xp": 300,
            "cash": 3000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "D7",
            "period": "daily",
            "event": "",
            "text": "Destroy a Vehicle",
            "icon": "Veh_tank",
            "stat": "VehicleKills",
            "goal": 1,
            "xp": 400,
            "cash": 4000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W0",
            "period": "weekly",
            "event": "",
            "text": "Get 75 Eliminations",
            "icon": "Skull",
            "stat": "Kills",
            "goal": 75,
            "xp": 1000,
            "cash": 10000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W1",
            "period": "weekly",
            "event": "",
            "text": "Win 5 Matches",
            "icon": "Rank",
            "stat": "Wins",
            "goal": 5,
            "xp": 1000,
            "cash": 0,
            "camo": "cyber",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W2",
            "period": "weekly",
            "event": "",
            "text": "Revive 10 Teammates",
            "icon": "Medical",
            "stat": "Revives",
            "goal": 10,
            "xp": 1000,
            "cash": 7500,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W3",
            "period": "weekly",
            "event": "",
            "text": "Get 25 Eliminations with Primary Weapons",
            "icon": "Ammo",
            "stat": "PrimaryKills",
            "goal": 25,
            "xp": 1000,
            "cash": 7500,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W4",
            "period": "weekly",
            "event": "",
            "text": "Earn $50,000 in Matches",
            "icon": "Cash",
            "stat": "Earned",
            "goal": 50000,
            "xp": 1500,
            "cash": 15000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W5",
            "period": "weekly",
            "event": "",
            "text": "Play 5 Matches in a Party",
            "icon": "Friends",
            "stat": "PartyMatches",
            "goal": 5,
            "xp": 1200,
            "cash": 10000,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W6",
            "period": "weekly",
            "event": "",
            "text": "Get 25 Headshots",
            "icon": "Target",
            "stat": "Headshots",
            "goal": 25,
            "xp": 1500,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "sharp_eye",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "W7",
            "period": "weekly",
            "event": "",
            "text": "Destroy 5 Vehicles",
            "icon": "Veh_tank",
            "stat": "VehicleKills",
            "goal": 5,
            "xp": 1500,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "desert_night",
            "start": "",
            "end": ""
        },
        {
            "id": "S0",
            "period": "season",
            "event": "",
            "text": "Reach Level 10",
            "icon": "Crown",
            "stat": "Level",
            "goal": 10,
            "xp": 2500,
            "cash": 25000,
            "camo": "",
            "title": "VETERAN",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S1",
            "period": "season",
            "event": "",
            "text": "Get 500 Eliminations",
            "icon": "Skull",
            "stat": "Kills",
            "goal": 500,
            "xp": 5000,
            "cash": 0,
            "camo": "skulls",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S2",
            "period": "season",
            "event": "",
            "text": "Play 50 Matches",
            "icon": "Rank",
            "stat": "Matches",
            "goal": 50,
            "xp": 5000,
            "cash": 0,
            "camo": "blood",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S3",
            "period": "season",
            "event": "",
            "text": "Play 20 Matches in a Party",
            "icon": "Friends",
            "stat": "PartyMatches",
            "goal": 20,
            "xp": 3000,
            "cash": 30000,
            "camo": "",
            "title": "BROTHERS IN ARMS",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S4",
            "period": "season",
            "event": "",
            "text": "Win the Hot Zone 25 Times",
            "icon": "Shield",
            "stat": "Wins",
            "goal": 25,
            "xp": 4000,
            "cash": 0,
            "camo": "toxic",
            "title": "",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S5",
            "period": "season",
            "event": "",
            "text": "Deploy 100 Times",
            "icon": "Helmet",
            "stat": "Deploys",
            "goal": 100,
            "xp": 2000,
            "cash": 20000,
            "camo": "",
            "title": "PARATROOPER",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S6",
            "period": "season",
            "event": "",
            "text": "Get 100 Headshots",
            "icon": "Target",
            "stat": "Headshots",
            "goal": 100,
            "xp": 5000,
            "cash": 0,
            "camo": "",
            "title": "HEADHUNTER",
            "card": "",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        },
        {
            "id": "S7",
            "period": "season",
            "event": "",
            "text": "Destroy 25 Vehicles",
            "icon": "Veh_tank",
            "stat": "VehicleKills",
            "goal": 25,
            "xp": 5000,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "",
            "vehicleCamo": "ember",
            "start": "",
            "end": ""
        },
        {
            "id": "S8",
            "period": "season",
            "event": "",
            "text": "Revive 50 Teammates",
            "icon": "Medical",
            "stat": "Revives",
            "goal": 50,
            "xp": 4000,
            "cash": 0,
            "camo": "",
            "title": "",
            "card": "field_medic",
            "vehicleCamo": "",
            "start": "",
            "end": ""
        }
    ]
}
JSON, true);
