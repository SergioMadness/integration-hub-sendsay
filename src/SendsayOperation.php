<?php

declare(strict_types=1);

namespace professionalweb\IntegrationHub\Sendsay;

use professionalweb\IntegrationHub\Sendsay\Interfaces\SendDataSubsystem;

enum SendsayOperation: string
{
    case SaveMember = SendDataSubsystem::SEND_DATA_SUBSYSTEM_ID;
    case GetMember = 'sendsay-get-member';
    case MemberExists = 'sendsay-member-exists';
    case AddToGroup = 'sendsay-add-to-group';
    case RemoveFromGroup = 'sendsay-remove-from-group';
    case ImportMembers = 'sendsay-import-members';
    case SendIssue = 'sendsay-send-issue';
    case StartSequence = 'sendsay-start-sequence';
    case PauseSequence = 'sendsay-pause-sequence';
    case ResumeSequence = 'sendsay-resume-sequence';
    case StopSequence = 'sendsay-stop-sequence';
    case GetTrack = 'sendsay-get-track';
    case Statistics = 'sendsay-statistics';

    public function label(): string
    {
        return match ($this) {
            self::SaveMember => 'Создать или обновить контакт',
            self::GetMember => 'Получить данные контакта',
            self::MemberExists => 'Проверить наличие контакта',
            self::AddToGroup => 'Добавить контакт в список',
            self::RemoveFromGroup => 'Исключить контакт из списка',
            self::ImportMembers => 'Импортировать контакты',
            self::SendIssue => 'Отправить письмо или рассылку',
            self::StartSequence => 'Добавить участников в сценарий',
            self::PauseSequence => 'Приостановить участие в сценарии',
            self::ResumeSequence => 'Возобновить участие в сценарии',
            self::StopSequence => 'Исключить участников из сценария',
            self::GetTrack => 'Проверить статус задания',
            self::Statistics => 'Получить статистику рассылок',
        };
    }

    public function action(): string
    {
        return match ($this) {
            self::SaveMember, self::AddToGroup, self::RemoveFromGroup => 'member.set',
            self::GetMember => 'member.get',
            self::MemberExists => 'member.exists',
            self::ImportMembers => 'member.import',
            self::SendIssue => 'issue.send',
            self::StartSequence => 'sequence.member.start',
            self::PauseSequence => 'sequence.member.pause',
            self::ResumeSequence => 'sequence.member.resume',
            self::StopSequence => 'sequence.member.stop',
            self::GetTrack => 'track.get',
            self::Statistics => 'stat.uni',
        };
    }
}
