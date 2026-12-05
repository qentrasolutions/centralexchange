<?php

declare(strict_types=1);

namespace Cenx\Tests\Unit\Import;

use ZipArchive;

/**
 * Erfundene 3CX-v18-Sicherung für Tests. Aufbau wie ein echter Export,
 * Namen, Nummern, MAC-Adressen und Zugangsdaten sind ausgedacht.
 */
final class ThreeCxFixture
{
    public static function xml(string $version = '18.0.9.31'): string
    {
        $ext = static function (string $number, string $first, string $last, string $pin, string $phones = '', string $email = ''): string {
            return <<<XML
                <Extension>
                    <AuthID>{$number}auth</AuthID>
                    <AuthPassword>Alt-Passwort-{$number}</AuthPassword>
                    <EmailAddress>{$email}</EmailAddress>
                    <Enabled>True</Enabled>
                    <FirstName>{$first}</FirstName>
                    <LastName>{$last}</LastName>
                    <FwdProfiles>
                        <FwdProfile>
                            <AvailableRoute>
                                <NoAnswer InternalInactive="true"><AllCalls><To>VoiceMail</To><Internal DN="{$number}" /></AllCalls></NoAnswer>
                                <Busy InternalInactive="true"><AllCalls><To>Extension</To><Internal DN="2002" /></AllCalls></Busy>
                                <NotRegistered InternalInactive="true"><AllCalls><To>External</To><External>06641234567</External></AllCalls></NotRegistered>
                            </AvailableRoute>
                            <Name>Available</Name>
                        </FwdProfile>
                        <FwdProfile>
                            <AwayRoute><External OutOfHoursInactive="true"><AllHours><To>Extension</To><Internal DN="2002" /></AllHours></External></AwayRoute>
                            <Name>Away</Name>
                        </FwdProfile>
                    </FwdProfiles>
                    <NoAnswerTimeout>25</NoAnswerTimeout>
                    <OutboundCallerID>0043123456701</OutboundCallerID>
                    <PhoneDevices>{$phones}</PhoneDevices>
                    <RecordCalls>False</RecordCalls>
                    <VMEnabled>True</VMEnabled>
                    <VMPIN>{$pin}</VMPIN>
                    <Number>{$number}</Number>
                    <Properties>
                        <DNProperty><Name>MOBILENUMBER</Name><Type>String</Type><Value></Value></DNProperty>
                    </Properties>
                </Extension>
XML;
        };
        $yealink = '<PhoneDevice><Interface>192.0.2.10</Interface><MAC>80:5E:C0:00:00:01</MAC>'
            . '<ProvisioningFilename2>Yealink T46</ProvisioningFilename2><Settings>&lt;geheim/&gt;</Settings>'
            . '<TemplateFilename>yealinkT4xeol.ph.xml</TemplateFilename></PhoneDevice>';
        $fanvil = '<PhoneDevice><MAC>0c383e000002</MAC><ProvisioningFilename2>Fanvil X4</ProvisioningFilename2>'
            . '<TemplateFilename>fanvil.ph.xml</TemplateFilename></PhoneDevice>';

        $extensions = $ext('2001', 'Anna', 'Beispiel', '1234', $yealink, 'anna@example.at')
            . $ext('2002', 'Bernd', 'Muster', '12', $fanvil)
            . $ext('2003', '', 'Empfang', '4711');

        return <<<XML
<?xml version="1.0" encoding="utf-8"?>
<PhoneSystem>
    <header><version>{$version}</version><Date>1/1/2026 1:00:00 AM</Date><TenantName></TenantName></header>
    <Parameters>
        <Parameter><Name>PARK</Name><Type>String</Type><Value>*0</Value></Parameter>
        <Parameter><Name>PICKUP</Name><Type>String</Type><Value>*20*</Value></Parameter>
        <Parameter><Name>COUNTRYCODE</Name><Type>String</Type><Value>43</Value></Parameter>
        <Parameter><Name>SHAREDPARKINGCOUNT</Name><Type>String</Type><Value>5</Value></Parameter>
    </Parameters>
    <Gateways>
        <Gateway><Name>WebMeeting bridge</Name><Type>BridgeMaster</Type><Port>0</Port></Gateway>
        <VoipProvider>
            <ProxyHost>proxy.example.net</ProxyHost>
            <ProxyPort>5060</ProxyPort>
            <Codecs><codec RFCName="PCMA" /><codec RFCName="G722" /></Codecs>
            <SRTPMode>SRTPDisabled</SRTPMode>
            <Host>sip.example.net</Host>
            <Name>TESTPROVIDER</Name>
            <Port>0</Port>
            <RequireRegistrationFor>InOutCalls</RequireRegistrationFor>
            <TemplateFilename>testprovider.pv.xml</TemplateFilename>
            <Type>Provider</Type>
        </VoipProvider>
    </Gateways>
    <DeniedIPs><BlackListEntry /><BlackListEntry /></DeniedIPs>
    <Tenants>
        <Tenant>
            <Name>Test</Name>
            <PhoneBookEntries>
                <PhoneBookEntry><FirstName>Clara</FirstName><LastName>Kunde</LastName><CompanyName>Beispiel GmbH</CompanyName><PhoneNumber>01987654</PhoneNumber></PhoneBookEntry>
            </PhoneBookEntries>
            <OfficeHolidays />
            <Groups>
                <Group>
                    <Members><Member DN="2001" IsPrimary="True" /><Member DN="2002" IsPrimary="True" /></Members>
                    <Name>__DEFAULT__</Name>
                    <Number>GRP1</Number>
                </Group>
            </Groups>
            <OutboundRules>
                <OutboundRule>
                    <OutboundRoutes><OutboundRoute><StripDigits>0</StripDigits><Gateway>TESTPROVIDER</Gateway></OutboundRoute><OutboundRoute><StripDigits>0</StripDigits></OutboundRoute></OutboundRoutes>
                    <DNGroups /><DNRanges /><ExternalLines />
                    <Name>Alle</Name><NumberOfRoutes>5</NumberOfRoutes><Prefix>0,1,2,3,4,5,6,7,8,9</Prefix><Priority>4</Priority>
                </OutboundRule>
                <OutboundRule>
                    <OutboundRoutes><OutboundRoute><StripDigits>1</StripDigits><Prepend>00</Prepend><Gateway>TESTPROVIDER</Gateway></OutboundRoute></OutboundRoutes>
                    <DNGroups /><DNRanges /><ExternalLines />
                    <Name>Plus</Name><Prefix>+</Prefix><Priority>5</Priority>
                </OutboundRule>
                <OutboundRule>
                    <OutboundRoutes><OutboundRoute><StripDigits>0</StripDigits><Gateway>TESTPROVIDER</Gateway></OutboundRoute></OutboundRoutes>
                    <DNGroups /><DNRanges /><ExternalLines />
                    <Name>EM_No_Rettung</Name><Prefix>144</Prefix><Priority>1</Priority><NumberLengthRanges>3</NumberLengthRanges>
                </OutboundRule>
                <OutboundRule>
                    <OutboundRoutes><OutboundRoute><StripDigits>2</StripDigits><Gateway>TESTPROVIDER</Gateway></OutboundRoute></OutboundRoutes>
                    <DNGroups /><DNRanges>2001-2002</DNRanges><ExternalLines />
                    <Name>Ausland</Name><Prefix>00</Prefix><Priority>6</Priority><NumberLengthRanges>8-15</NumberLengthRanges>
                </OutboundRule>
            </OutboundRules>
            <DN>
                <ParkExtension><Number>SP0</Number></ParkExtension>
                <IVR>
                    <Name>Out of office IVR</Name>
                    <PromptFilename>OfficeClosed.wav</PromptFilename>
                    <Timeout>1</Timeout>
                    <TimeoutForwardType>EndCall</TimeoutForwardType>
                    <Number>HOL</Number>
                    <Properties><DNProperty><Name>ENABLE_HOLIDAYSERVICEIVR</Name><Type>String</Type><Value>1</Value></DNProperty></Properties>
                </IVR>
                <IVR>
                    <Name>PIN Protect IVR</Name>
                    <PromptFilename> </PromptFilename>
                    <Number>7777</Number>
                    <Properties><DNProperty><Name>PINPROTECTIONIVR</Name><Type>String</Type><Value>1</Value></DNProperty></Properties>
                </IVR>
                <IVR>
                    <Name>Hauptmenü</Name>
                    <PromptFilename>menu.wav</PromptFilename>
                    <Timeout>7</Timeout>
                    <TimeoutForwardType>Extension</TimeoutForwardType>
                    <TimeoutForwardDN>2003</TimeoutForwardDN>
                    <Number>800</Number>
                    <Forwards>
                        <IVRForward><Number>1</Number><ForwardType>Extension</ForwardType><ForwardDN>2001</ForwardDN></IVRForward>
                        <IVRForward><Number>2</Number><ForwardType>RingGroup</ForwardType><ForwardDN>600</ForwardDN></IVRForward>
                        <IVRForward><Number>9</Number><ForwardType>Fax</ForwardType><ForwardDN>888</ForwardDN></IVRForward>
                    </Forwards>
                </IVR>
                <ConferencePlaceExtension><Number>700</Number></ConferencePlaceExtension>
                <FaxExtension><AuthID>fax</AuthID><AuthPassword>Fax-geheim</AuthPassword><Number>888</Number></FaxExtension>
                {$extensions}
                <ExternalLine>
                    <AuthID>bridge</AuthID><AuthPassword>x</AuthPassword><Gateway>WebMeeting bridge</Gateway>
                    <RoutingRules><ExternalLineRule><Conditions><CallType Type="AllCalls" /><Condition Type="ForwardAll" /><Hours Type="OfficeHours" /></Conditions>
                        <ForwardDestinations><OfficeHoursDestination><To>Extension</To></OfficeHoursDestination></ForwardDestinations></ExternalLineRule></RoutingRules>
                    <Number>90000</Number>
                </ExternalLine>
                <ExternalLine>
                    <AuthID>kunde4711</AuthID>
                    <AuthPassword>Trunk-Geheim-42</AuthPassword>
                    <Direction>Both</Direction>
                    <Gateway>TESTPROVIDER</Gateway>
                    <RoutingRules>
                        <ExternalLineRule>
                            <Conditions><CallType Type="AllCalls" /><Condition Type="BasedOnDID" /><Hours Type="OfficeHours" /></Conditions>
                            <Data>0043123456701</Data>
                            <ForwardDestinations>
                                <AlterDestinationDuringOutOfOfficeHours>True</AlterDestinationDuringOutOfOfficeHours>
                                <AlterDestinationDuringHolidays>False</AlterDestinationDuringHolidays>
                                <OfficeHoursDestination><To>Extension</To><Internal DN="2001" /></OfficeHoursDestination>
                                <OutOfOfficeHoursDestination><To>VoiceMail</To><Internal DN="2001" /></OutOfOfficeHoursDestination>
                                <HolidaysDestination><To>IVR</To><Internal DN="HOL" /></HolidaysDestination>
                            </ForwardDestinations>
                        </ExternalLineRule>
                        <ExternalLineRule>
                            <Conditions><CallType Type="AllCalls" /><Condition Type="BasedOnDID" /><Hours Type="OfficeHours" /></Conditions>
                            <Data>0043123456702</Data>
                            <ForwardDestinations>
                                <AlterDestinationDuringOutOfOfficeHours>True</AlterDestinationDuringOutOfOfficeHours>
                                <OfficeHoursDestination><To>IVR</To><Internal DN="800" /></OfficeHoursDestination>
                                <OutOfOfficeHoursDestination><To>IVR</To><Internal DN="800" /></OutOfOfficeHoursDestination>
                                <HolidaysDestination><To>None</To></HolidaysDestination>
                            </ForwardDestinations>
                        </ExternalLineRule>
                        <ExternalLineRule>
                            <Conditions><CallType Type="AllCalls" /><Condition Type="ForwardAll" /><Hours Type="OfficeHours" /></Conditions>
                            <ForwardDestinations>
                                <AlterDestinationDuringOutOfOfficeHours>True</AlterDestinationDuringOutOfOfficeHours>
                                <OfficeHoursDestination><To>RingGroup</To><Internal DN="600" /></OfficeHoursDestination>
                                <OutOfOfficeHoursDestination><To>RingGroup</To><Internal DN="600" /></OutOfOfficeHoursDestination>
                                <HolidaysDestination><To>None</To></HolidaysDestination>
                            </ForwardDestinations>
                        </ExternalLineRule>
                    </RoutingRules>
                    <SimultaneousCalls>4</SimultaneousCalls>
                    <Number>10000</Number>
                    <DIDNumbers>0043123456701,0043123456702,0043123456703,*99</DIDNumbers>
                    <ExternalNumber>004312345670</ExternalNumber>
                    <OutboundCallerID>004312345670</OutboundCallerID>
                </ExternalLine>
                <RingGroup>
                    <Destination><To>VoiceMail</To><Internal DN="2003" /></Destination>
                    <Members><Member DN="2001" /><Member DN="2002" /><Member DN="2999" /></Members>
                    <Name>Zentrale</Name><RingStrategy>Hunt</RingStrategy><RingTime>15</RingTime><Number>600</Number>
                </RingGroup>
                <RingGroup>
                    <Destination><To>None</To></Destination>
                    <Members><Member DN="2001" /><Member DN="2002" /></Members>
                    <Name>Lager-Durchsage</Name><RingStrategy>Paging</RingStrategy><RingTime>20</RingTime><Number>650</Number>
                </RingGroup>
                <Queue>
                    <Name>Support</Name><Number>660</Number><PollingStrategy>LongestWaiting</PollingStrategy>
                    <RingTimeout>12</RingTimeout><MasterTimeout>120</MasterTimeout><WrapUpTime>5</WrapUpTime>
                    <Agents><QueueAgent DN="2002" /><QueueAgent DN="2003" /></Agents>
                </Queue>
            </DN>
            <Hours HoursType="AllHours" IgnoreHolidays="False" />
        </Tenant>
    </Tenants>
    <license><licensekey>XXXX-TEST</licensekey></license>
    <fqdn><externalFqdn>test.example.net</externalFqdn></fqdn>
    <mailSettings><mailServerHost>smtp.example.net</mailServerHost><mailServerPassword>Mail-geheim</mailServerPassword></mailSettings>
</PhoneSystem>
XML;
    }

    /**
     * Baut das ZIP; $xml = null lässt die Konfiguration weg.
     */
    public static function zip(string $path, ?string $xml = null, bool $withConfig = true): string
    {
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('metadata', 'test');
        if ($withConfig) {
            $zip->addFromString('1234567890Db.xml', "\xEF\xBB\xBF" . ($xml ?? self::xml()));
        }
        $zip->addFromString('httpprompts/OfficeClosed.wav', self::wav(800));
        $zip->addFromString('vmailprompts/800/menu.wav', self::wav(1600));
        $zip->addFromString('vmailprompts/2001/greetings.xml', '<?xml version="1.0"?><overrides>'
            . '<greeting profile="default" file="begruessung.wav" /></overrides>');
        $zip->addFromString('vmailprompts/2001/begruessung.wav', self::wav(400));
        $zip->addFromString('DbTables/cl_calls.csv', "id,start\n1,a\n2,b\n3,c\n");
        $zip->addFromString('DbTables/chat_message.csv', "id\n1\n");
        $zip->addFromString('Certificates/test.pem', 'x');
        $zip->close();

        return $path;
    }

    /**
     * Stille als WAV, 8 kHz, 16 bit, mono.
     */
    public static function wav(int $samples): string
    {
        $data = str_repeat("\0\0", $samples);

        return 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVE'
            . 'fmt ' . pack('VvvVVvv', 16, 1, 1, 8000, 16000, 2, 16)
            . 'data' . pack('V', strlen($data)) . $data;
    }
}
