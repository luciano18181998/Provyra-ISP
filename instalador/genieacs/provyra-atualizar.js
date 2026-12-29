// Provyra-ISP: relê os dados da ONT sozinho (sinal, PPPoE, aparelhos e Wi-Fi a cada 5 min; resto 1x por dia).
// Para voltar ao comportamento antigo, apague o preset "provyra-atualizar".
const m5 = Date.now(300000);
const dia = Date.now(86400000);

if (declare("InternetGatewayDevice.ManagementServer.URL", {value: 1}).size) {
  const r = "InternetGatewayDevice.";
  // Connection request (ACS chama a ONT na hora, pela VPN): usuário e senha conhecidos pelo GenieACS
  declare(r + "ManagementServer.ConnectionRequestUsername", {value: 1}, {value: "__CR_USUARIO__"});
  declare(r + "ManagementServer.ConnectionRequestPassword", {value: 1}, {value: "__CR_SENHA__"});
  declare(r + "DeviceInfo.UpTime", {value: m5});
  declare(r + "DeviceInfo.*", {value: dia});
  // As duas grafias: Huawei usa "Interafce" (assim mesmo), TP-Link usa "Interface".
  declare(r + "WANDevice.*.X_GponInterafceConfig.*", {value: m5});
  declare(r + "WANDevice.*.X_GponInterfaceConfig.*", {value: m5});
  declare(r + "WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ConnectionStatus", {value: m5});
  declare(r + "WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.ExternalIPAddress", {value: m5});
  declare(r + "WANDevice.*.WANConnectionDevice.*.WANPPPConnection.*.Username", {value: dia});
  declare(r + "WANDevice.*.WANConnectionDevice.*.WANIPConnection.*.ExternalIPAddress", {value: m5});
  declare(r + "LANDevice.*.Hosts.Host.*.*", {path: m5, value: m5});
  declare(r + "LANDevice.*.WLANConfiguration.*.TotalAssociations", {value: m5});
  declare(r + "LANDevice.*.WLANConfiguration.*.AssociatedDevice.*.*", {path: m5, value: m5});
  declare(r + "LANDevice.*.WLANConfiguration.*.SSID", {value: dia});
  declare(r + "LANDevice.*.WLANConfiguration.*.Enable", {value: dia});
  declare(r + "LANDevice.*.WLANConfiguration.*.Standard", {value: dia});
  declare(r + "LANDevice.*.WLANConfiguration.*.Channel", {value: dia});
} else if (declare("Device.ManagementServer.URL", {value: 1}).size) {
  const r = "Device.";
  // Connection request (ACS chama a ONT na hora, pela VPN): usuário e senha conhecidos pelo GenieACS
  declare(r + "ManagementServer.ConnectionRequestUsername", {value: 1}, {value: "__CR_USUARIO__"});
  declare(r + "ManagementServer.ConnectionRequestPassword", {value: 1}, {value: "__CR_SENHA__"});
  declare(r + "DeviceInfo.UpTime", {value: m5});
  declare(r + "DeviceInfo.*", {value: dia});
  declare(r + "Optical.Interface.*.*", {value: m5});
  declare(r + "PPP.Interface.*.Status", {value: m5});
  declare(r + "PPP.Interface.*.Username", {value: dia});
  declare(r + "IP.Interface.*.IPv4Address.*.IPAddress", {path: m5, value: m5});
  declare(r + "Hosts.Host.*.*", {path: m5, value: m5});
  declare(r + "WiFi.AccessPoint.*.AssociatedDevice.*.*", {path: m5, value: m5});
  declare(r + "WiFi.SSID.*.SSID", {value: dia});
  declare(r + "WiFi.SSID.*.Enable", {value: dia});
  declare(r + "WiFi.SSID.*.LowerLayers", {value: dia});
  declare(r + "WiFi.Radio.*.OperatingFrequencyBand", {value: dia});
}
