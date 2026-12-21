<?php
include 'functions.php';
$page='help';
include 'header.php';
?>
    <h2>Overview of the Hotspot Dashboard</h2>

    <h3>Dashboard Page</h3>
    <p>
        The <b>Dashboard</b> page provides an overview of the current status and activities of your M17 hotspot.
    </p>
    <ul>
        <li><b>Transceiver:</b> What the radio is set to, from the m17-gateway configuration file: the HAT, the RX and TX frequencies, simplex or duplex, and the receive and transmit settings the HAT uses (SX1255: the receive gain or the AGC, and the DAC and mixer gains; MMDVM: RX level, TX deviation and, on hotspot boards, the TX level; CC1200: the power). When you are logged in as admin, <b>edit</b> turns them into fields. <b>Save &amp; restart</b> has m17-gateway check the new settings first, so nothing is saved that it would refuse (a frequency out of the HAT's range, for example), then saves them and restarts the gateway once.</li>
        <li><b>Gateway status:</b> The node call sign, whether m17-gateway is running, the reflector and module it is connected to, read from its log, and the radio state. With no reflector configured it shows <b>None (RF only)</b>. When you are logged in as admin, the reflector and module are drop-down lists: picking another one saves it to the gateway configuration and restarts m17-gateway, which then connects to it. They turn red while the gateway is not connected. <b>Radio state</b> shows either <b>Listening</b> (no transmission at all), <b>RX: &lt;call sign&gt;</b> (a radio near the hotspot is transmitting and the hotspot is receiving it via RF) or <b>TX: &lt;call sign&gt;</b> (a remote station is transmitting, your hotspot receives the data via the internet and transmits it via RF).</li>
        <li><b>System:</b> The Raspberry Pi itself: the board, the CPU load and temperature (orange from 70 °C, red from 80 °C, where the Pi starts to slow down), the memory and SD card in use, and the Pi's clock in the dashboard's time zone, with the uptime. "Clock not synchronized" means the Pi hasn't set its time from the internet, so the times in the log may be wrong. A red <b>Under-voltage</b> line appears while the Pi reports that its supply is too weak: use a better power supply or cable, as it can cause crashes and SD card damage.</li>
        <li><b>Recent activity:</b> The latest transmissions, newest first: time, source and destination call sign, interface, type, bit error rate and duration. <b>RF</b> means a radio near your hotspot, <b>Internet</b> a remote station via the reflector. The bit error rate (BER, before error correction) is known for RF only: green is clean, orange marginal, red bad. A channel access number (CAN) is shown next to the destination when it isn't 0. The table shows as many rows as fit the window and scrolls for the rest; how many it keeps is set on the Settings page. Clicking a call sign opens it on QRZ.com.</li>
    </ul>

    <h3>Messaging Page</h3>
    <p>
        The <b>Messaging</b> page lists the text messages received by the gateway, newest first.
    </p>

    <h3>Map Page</h3>
    <p>
        The <b>Map</b> page shows the M17 stations that have sent their position (a GNSS packet), heard via RF or through the reflector. The dashboard reads them from the m17-gateway log and puts a pin on the map for each call sign, at its latest position. A pin stays for the "Map marker TTL" set on the Settings page. The map is OpenStreetMap; zoomed out, where it doesn't draw country borders itself, the dashboard draws them, from Natural Earth.
    </p>

    <h3>Gateway Page</h3>
    <p>
        The <b>Gateway</b> page allows the hotspot user to configure essential gateway parameters such as:
    </p>
    <ul>
        <li><b>General - Callsign:</b> most likely the owners call sign plus an H for Hotspot</li>
        <li><b>General - DashboardLog:</b> The full path to where m17-gateway will write its log file (default: /opt/m17/m17-gateway/dashboard.log)</li>
        <li><b>Radio - RXFrequency:</b> The receive frequency of your hotspot, in Hz</li>
        <li><b>Radio - TXFrequency:</b> The transmit frequency of your hotspot, in Hz</li>
        <li><b>General - AudioDir:</b> The directory of the voice clips m17-gateway uses for link announcements (default: audio/)</li>
        <li><b>Radio - Power:</b> CC1200 HATs only. The output power of your hotspot, in dBm, -16 to 14 (default: 10). SX1255 HATs set their level with DACGain and MixerGain, MMDVM boards with RFLevel</li>
        <li><b>Radio - AFC:</b> CC1200 HATs only. Enable/disable the automatic frequency correction (default: true)</li>
        <li><b>Radio - FrequencyCorr:</b> Manual frequency correction if your hotspot is not exactly on frequency (default: 0, can be positive or negative)</li>
        <li><b>Radio - Duplex:</b> Defines if a simplex or duplex hotspot is used (default: false)</li>
        <li><b>Radio - RXHoldoff / PacketGap:</b> Before sending a packet (a text message), m17-gateway waits until nothing has been received for RXHoldoff, and at least PacketGap after its own last transmission (default: 500ms and 250ms)</li>
        <li><b>Reflector - HostFile:</b> Location of the M17 host file, which lists all M17 reflectors with their addresses and ports. The installer points it to the dashboard's copy, which the "Update hostfile" button on the Settings page refreshes (default: /opt/m17/rpi-dashboard/files/M17Hosts.txt)</li>
        <li><b>Reflector - OverrideHostFile:</b> Location of the M17 host override file. Use this file to add custom reflectors that are not in the official host file (default: /opt/m17/rpi-dashboard/files/OverrideHosts.txt)</li>
        <li><b>Reflector - Name:</b> The reflector you want to connect to. Leave it empty to run without a reflector, RF only (default: M17-M17)</li>
        <li><b>Reflector - Module:</b> The reflector module you want to connect to (default: C)</li>
        <li><b>Log - Level:</b> The log level of m17-gateway: ERROR, WARN (m17-gateway 0.11.8 or later), INFO or DEBUG. Affects the detail but also the size of the log (default: DEBUG)</li>
        <li><b>Modem - Type:</b> The HAT type: cc1200, cc1200v2, sx1255 or mmdvm. The installer sets it to match the HAT you select</li>
        <li><b>Modem - Port:</b> CC1200 and MMDVM HATs. The serial port m17-gateway uses to talk to the HAT (default: /dev/ttyAMA0)</li>
        <li><b>Modem - Speed:</b> CC1200 and MMDVM HATs. Baud rate of the serial connection (default: 460800 for CC1200, typically 115200 or 460800 for MMDVM)</li>
        <li><b>Modem - NRSTPin / Boot0Pin:</b> CC1200 HATs only. GPIO pins used to reset the HAT and to start its bootloader (default: 21 and 20)</li>
        <li><b>Modem - ZMQPort:</b> CC1200 HATs only. For debugging: publishes the received baseband on this TCP port (default: 0, off)</li>
        <li><b>Modem - ALSACaptureDevice / ALSAPlaybackDevice:</b> SX1255 HATs only. The sound devices for receiving and transmitting, chosen from a list of the devices found on the Raspberry Pi. "Automatic" lets m17-gateway find the SX1255 itself, which normally works (default: Automatic)</li>
        <li><b>Modem - SPIDevice / GPIOChip / ResetPin:</b> SX1255 HATs only. How m17-gateway controls the chip and resets it (default: /dev/spidev0.0, gpiochip0 and 25). Change them only for another board</li>
        <li><b>Modem - LNAGain:</b> SX1255 HATs only. Receive gain of the low-noise amplifier, in dB: 0, 12, 24, 36, 42 or 48 (default: 24). Without the AGC it is a compromise: too little and weak stations are lost in the noise, too much and a strong one nearby overloads the receiver. Both show as a rising bit error rate (BER) in Recent activity. With the AGC on it is the most gain the AGC uses: set it to 48</li>
        <li><b>Modem - PGAGain:</b> SX1255 HATs only. Receive gain of the programmable amplifier after the mixer, 0 to 30 dB in 2 dB steps (default: 0). With the AGC on it is the most PGA gain the AGC uses: set it to 24</li>
        <li><b>Modem - AGC:</b> SX1255 HATs only. Automatic gain control: m17-gateway sets the LNA and PGA gains itself from the received signal, turning them down when a strong station comes near overloading the receiver and back up after a quiet time (default: false). This page shows only settings that are in the configuration file: to turn the AGC on, add <code>AGC = true</code> to the [Modem] section of /etc/m17-gateway.ini once, then it is listed here (m17-gateway with AGC support only)</li>
        <li><b>Modem - AGCRelease:</b> SX1255 HATs only. Seconds the received signal must stay quiet before the AGC gives gain back, at least 1 (default: 10). Long enough that the gain stays down between the overs of a nearby station, whose next over would otherwise start by overloading the receiver</li>
        <li><b>Modem - DACGain / MixerGain:</b> SX1255 HATs only. Together they set the transmit level: DACGain 0, -3, -6 or -9 dB, MixerGain -37.5 to -7.5 dB in 2 dB steps (default: -3 and -12). Both are relative to the chip's full scale, not the power at the antenna</li>
        <li><b>Modem - RawIQCapture / RawIQSeconds:</b> SX1255 HATs only. For diagnostics: write RawIQSeconds of the raw received I/Q samples to this file, then stop (about 1 MB a second; default: empty, off, and 20)</li>
        <li><b>Modem - Protocol:</b> MMDVM boards only. How the board is connected: uart</li>
        <li><b>Modem - RXInvert / TXInvert / PTTInvert:</b> MMDVM boards only. Invert the received signal, the transmitted signal or the PTT line (default: false, true and false)</li>
        <li><b>Modem - Debug:</b> MMDVM boards only. Ask the firmware for debug messages, logged at DEBUG level (default: false)</li>
        <li><b>Modem - TXDelay / TXHang:</b> MMDVM boards only. Extra delay after keying up, in milliseconds, and how long the transmitter stays keyed after a transmission, in seconds (default: 100 and 5)</li>
        <li><b>Modem - RXLevel / TXLevel:</b> MMDVM boards only. Receive level and transmit level (deviation), in percent (default: 50 and 50)</li>
        <li><b>Modem - RXDCOffset / TXDCOffset:</b> MMDVM boards only. DC offsets of the received and transmitted signal, -128 to 127 (default: 0)</li>
        <li><b>Modem - RFLevel:</b> MMDVM_HS boards only. Transmit power in percent, 0 to 100 (default: 100)</li>
    </ul>
    <p>
        Settings with a fixed set of values (reflector and module, true/false settings, log level, HAT type, the SX1255 gains) are picked from lists, so a typo can't slip in: m17-gateway quietly uses the default for a value it can't read. Please note that all fields on this page are extracted from the gateway configuration file. If a new configuration item will be added to the config file, it will show up here, too. If an item will be removed, it will disappear here.
    </p>

    <h3>Admin Login</h3>
    <p>
        The <b>Gateway</b> and <b>Settings</b> pages require the admin password. Set it on the Raspberry Pi with <i>sudo -u www-data php /opt/m17/rpi-dashboard/set_password.php</i>. Once logged in, you can change it on the <b>Settings</b> page.
    </p>

    <h3>Settings Page</h3>
    <p>
        The <b>Settings</b> page is used to configure the dashboard itself and to control the gateway and the Raspberry Pi. Here, you can adjust:
    </p>
    <ul>
        <li><b>M17 Gateway Log File:</b> Location of the log file generated by m17-gateway: either the symlink in the dashboard's <i>files/</i> directory (default: files/dashboard.log) or the file itself</li>
        <li><b>M17 Gateway Configuration File:</b> Location of the m17-gateway configuration file: either the symlink in the dashboard's <i>files/</i> directory (default: files/m17-gateway.ini) or the file itself</li>
        <li><b>Max. Text Messages:</b> The maximum number of messages shown on the "Messaging" page (default: 20)</li>
        <li><b>"Recent activity": Entries to Keep:</b> How many transmissions the "Recent activity" table on the dashboard holds. The table shows as many as fit the window and scrolls for the rest, so this sets how far back you can scroll, not the table's height (default: 50)</li>
        <li><b>Timezone:</b> Drop down box with all possible time zones. This will change the time displayed in the dashboard's last heard list (default: UTC)</li>
        <li><b>Unit System:</b> Drop down box with 'Imperial' and 'Metric'. This will change how dates, times and others will be displayed/calculated  (default: Metric)</li>
        <li><b>Map Marker TTL:</b> Defines how many minutes after the last transmission the position of a station is still displayed on the map. (default: 43200 (30 days))</li>
    </ul>
    <p>
        You can furthermore execute a few selected operating system commands via the following buttons:
    </p>
    <ul>
        <li><b>M17 Gateway Service:</b> Start, stop, restart the m17-gateway or query its status.</li>
        <li><b>M17 Gateway Raw Log:</b> Show the raw log of m17-gateway. This is mostly used for debugging purposes.</li>
        <li><b>Show Hostfile:</b> List the M17 host file. You can check in its header if it is up to date.</li>
        <li><b>Update Hostfile:</b> Download the latest M17 host file to the hotspot.</li>
        <li><b>Device Control:</b> Reboot or shut down the Raspberry Pi. Always shut down before unplugging the power, and wait until the green activity LED has stopped blinking: pulling the power while the Pi is writing can corrupt its SD card.</li>
    </ul>

    <h2>FAQ</h2>
    <ul>
        <li><b>Q: How do I update the dashboard and/or m17-gateway?</b><br>
            <b>A:</b> Run the <a href="https://github.com/M17-Project/m17-hotspot-installer" target="_blank" rel="noopener">M17 Hotspot Installer</a> again. It not only installs all the software the hotspot needs but also updates it.</li>

        <li><b>Q: Why are some stations not showing up on the map page?</b><br>
            <b>A:</b> Stations need to send their location via the M17 network in order to appear on the map. Only radios with a GPS module and a firmware that supports this can send this data out of the box.<br>

        <li><b>Q: How do I switch to another reflector or module?</b><br>
            <b>A:</b> Log in, then pick the new reflector or module from the drop-down lists in the Gateway status card on the Dashboard. The gateway restarts and connects to it. The same lists are also on the "Gateway" page.</li>

        <li><b>Q: How do I change the frequency or the receive gain?</b><br>
            <b>A:</b> Log in, then click <b>edit</b> on the Transceiver card of the Dashboard, change the values and click <b>Save &amp; restart</b>. m17-gateway checks them first, so a value it would refuse is not saved. All settings are also on the "Gateway" page.</li>

        <li><b>Q: A reflector is missing from the list. Why?</b><br>
            <b>A:</b> The list comes from the M17 host file, built from the <a href="https://dvref.com/" target="_blank" rel="noopener">DVRef</a> reflector registry: a reflector its sysop hasn't registered there isn't in it. "Update hostfile" on the Settings page fetches the latest. To use one that isn't listed, add a line <i>NAME address port</i> (for example <i>M17-XYZ 192.0.2.10 17000</i>) to <i>/opt/m17/rpi-dashboard/files/OverrideHosts.txt</i>; it then appears in the lists.</li>

        <li><b>Q: How can I restart the M17 Gateway from the command line?</b><br>
            <b>A:</b> <i>sudo systemctl start/stop/restart m17-gateway.service</i></li>

        <li><b>Q: Where are all the files located that have been installed by the M17 Hotspot Installer?</b><br>
            <b>A:</b> You will find these files in <i>/opt/m17/</i></li>

        <li><b>Q: How do I contribute to the project?</b><br>
            <b>A:</b> Fork the repository on GitHub, create a feature branch, and submit a pull request. Contributions are welcome!</li>
    </ul>

    <h2>Need more Help?</h2>
    <p>
        <b>If you need more help, please <a href="https://m17project.org/contact/" target="_blank">contact us</a>. We are here to help!</b>
    </p>

    <h2>Links</h2>
    <ul>
        <li><a href="https://m17project.org" target="_blank">M17 Project Homepage</a></li>
        <li><a href="https://wiki.m17project.org" target="_blank">M17 Project Wiki</a></li>
        <li><a href="https://github.com/M17-Project/rpi-dashboard" target="_blank">M17 Dashboard GitHub Repository</a></li>
        <li><a href="https://github.com/M17-Project" target="_blank">M17 Project GitHub Organization</a></li>
    </ul>

<?php include 'footer.php';?>
