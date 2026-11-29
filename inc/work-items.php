<?php
/**
 * Work gallery items — the technicians' own photos and videos from real service calls
 * (files in assets/work/). Rendered by template-parts/work-gallery.php on every page.
 *
 * Order here = order on the site. Captions ('title'), alt texts and categories can be edited
 * by hand. Sizes come from the files: tw/th = card thumbnail (<slug>-t.webp), w/h = the large
 * image (<slug>.webp) or the video (<slug>.mp4, poster <slug>-poster.webp, 'dur' in seconds).
 * Categories: fridge | washer | dryer | dishwasher | oven | team (see hf_work_cats()).
 *
 * @package HamersFix
 */
if (!defined('ABSPATH')) exit;

return [
  ['slug' => 'technician-electric-range', 'type' => 'photo', 'cats' => ['oven', 'team'], 'title' => 'HamersFix technician servicing an electric range', 'alt' => 'HamersFix technician in a branded shirt working on the oven door of an electric range in a kitchen', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'gas-range-burners-lit', 'type' => 'photo', 'cats' => ['oven'], 'title' => 'Gas range with all four burners lighting evenly', 'alt' => 'Gas range with all four burners lit with steady blue flames', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'freezer-coil-steam-defrost', 'type' => 'video', 'cats' => ['fridge'], 'title' => 'Steam-defrosting an iced-over freezer coil', 'alt' => 'Technician using a steamer to defrost a frozen evaporator coil inside a freezer', 'tw' => 450, 'th' => 600, 'w' => 540, 'h' => 718, 'dur' => 74],
  ['slug' => 'front-load-washer-opened', 'type' => 'photo', 'cats' => ['washer'], 'title' => 'Front-load washer opened up for repair', 'alt' => 'Front-load washing machine with its front panel and door removed and the drum exposed', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'refrigerator-compressor', 'type' => 'photo', 'cats' => ['fridge'], 'title' => 'Refrigerator compressor replacement', 'alt' => 'Compressor with a service valve fitted in the machine compartment of an LG refrigerator', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'dryer-drum-motor-blower', 'type' => 'photo', 'cats' => ['dryer'], 'title' => 'Dryer taken apart: drum, motor and blower', 'alt' => 'Dryer with the front and drum removed, showing the motor, blower housing and heater duct', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dishwasher-racks-removed', 'type' => 'photo', 'cats' => ['dishwasher'], 'title' => 'Dishwasher stripped down for service', 'alt' => 'Dishwasher with the door lowered and racks removed next to a technician’s tool bag', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'freezer-evaporator-temperature', 'type' => 'photo', 'cats' => ['fridge'], 'title' => 'Checking the evaporator coil temperature', 'alt' => 'Infrared thermometer pointed at a frosted evaporator coil in a freezer', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'washer-motor-pulley-belt', 'type' => 'photo', 'cats' => ['washer'], 'title' => 'Washer drive motor, pulley and belt', 'alt' => 'Underside of a washing machine showing the drive motor, pulley and belt', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'burnt-power-terminal', 'type' => 'photo', 'cats' => [], 'title' => 'Burnt power connection found during diagnostics', 'alt' => 'Terminal block with an overheated, burnt power wire on the back of an appliance', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'technician-dishwasher-door', 'type' => 'photo', 'cats' => ['dishwasher', 'team'], 'title' => 'Refitting a dishwasher door panel', 'alt' => 'HamersFix technician holding a dishwasher inner door panel in a kitchen', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'stacked-laundry-center', 'type' => 'photo', 'cats' => ['washer', 'dryer'], 'title' => 'Stacked Whirlpool laundry center opened up', 'alt' => 'Whirlpool stacked washer and dryer with the dryer front lifted and the washer top open', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'refrigerator-compressor-swap', 'type' => 'photo', 'cats' => ['fridge'], 'title' => 'Refrigerator compressor swap', 'alt' => 'Two refrigerator compressors on the floor next to tools during a replacement', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'washer-drain-pump', 'type' => 'video', 'cats' => ['washer'], 'title' => 'Close-up of a washer drain pump and hoses', 'alt' => 'Close-up of the drain pump and hoses under a front-load washer', 'tw' => 800, 'th' => 600, 'w' => 960, 'h' => 540, 'dur' => 16],
  ['slug' => 'dishwasher-door-apart', 'type' => 'photo', 'cats' => ['dishwasher'], 'title' => 'Dishwasher door taken apart in the kitchen', 'alt' => 'Stainless dishwasher with the outer door panel removed and the inner door on the floor', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'gas-range-spark-module', 'type' => 'photo', 'cats' => ['oven'], 'title' => 'Gas range ignition wiring and spark module', 'alt' => 'Gloved hand holding a spark module with igniter wires under a gas cooktop', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dryer-drum-blower', 'type' => 'photo', 'cats' => ['dryer'], 'title' => 'Dryer drum and blower exposed', 'alt' => 'Dryer with the front removed showing the drum rear wall, blower and heater housing', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dishwasher-sump-spray-arm', 'type' => 'photo', 'cats' => ['dishwasher'], 'title' => 'Dishwasher sump and spray arm', 'alt' => 'Inside of a stainless dishwasher tub with the lower spray arm lifted off the sump', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'top-load-washer-opened', 'type' => 'photo', 'cats' => ['washer'], 'title' => 'Top-load washer with the top lifted', 'alt' => 'Top-load washing machine with its top panel lifted to reach the tub', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'range-control-panel-wiring', 'type' => 'photo', 'cats' => ['oven'], 'title' => 'Range control panel wiring', 'alt' => 'Back of a range control panel opened to show the wiring, next to a bit set', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dryer-temperature-check', 'type' => 'photo', 'cats' => ['dryer'], 'title' => 'Dryer temperature check', 'alt' => 'Infrared thermometer reading the temperature inside a dryer drum', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'service-van', 'type' => 'photo', 'cats' => ['team'], 'title' => 'Service van stocked with tools and parts', 'alt' => 'Open rear of a service van loaded with tool cases and boxed parts', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'technician-hamersfix-shirt', 'type' => 'photo', 'cats' => ['team'], 'title' => 'HamersFix technician at work', 'alt' => 'Back of a technician’s HamersFix Appliance Repair shirt while he works on a range', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dishwasher-diagnostics', 'type' => 'photo', 'cats' => ['dishwasher'], 'title' => 'Dishwasher diagnostics', 'alt' => 'Open dishwasher with its racks in place in a white kitchen', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'dryer-cabinet-apart', 'type' => 'photo', 'cats' => ['dryer'], 'title' => 'Dryer cabinet and front panel separated', 'alt' => 'Dryer cabinet and its front panel standing apart on a tile floor next to a tool bag', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'gas-cooktop-service', 'type' => 'photo', 'cats' => ['oven'], 'title' => 'Gas cooktop burner service', 'alt' => 'Gas range with the burner grates removed and a cordless driver on the cooktop', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'control-board-inspection', 'type' => 'photo', 'cats' => [], 'title' => 'Control board inspection', 'alt' => 'Electronic control board and wiring harnesses inside an appliance', 'tw' => 800, 'th' => 600, 'w' => 1600, 'h' => 900],
  ['slug' => 'top-load-washer-console', 'type' => 'photo', 'cats' => ['washer'], 'title' => 'Top-load washer console opened', 'alt' => 'Top-load washer in a laundry room with its control console opened', 'tw' => 450, 'th' => 600, 'w' => 900, 'h' => 1600],
  ['slug' => 'bosch-dishwasher-pulled-out', 'type' => 'photo', 'cats' => ['dishwasher'], 'title' => 'Bosch dishwasher pulled out from under the counter', 'alt' => 'Bosch dishwasher pulled out from under a granite counter for service', 'tw' => 450, 'th' => 600, 'w' => 1250, 'h' => 1600],
];
