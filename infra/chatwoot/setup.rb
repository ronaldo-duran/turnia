# SPDX-License-Identifier: AGPL-3.0-only
# Run with `make chatwoot-setup`. It can be repeated: it creates what is missing and connects every inbox to the agent.
#
# One Chatwoot account per tenant, so the staff of one business never sees the conversations of another.
# One bot for all of them, with the token and the secret taken from .env.
ActiveRecord::Base.logger = nil
$stdout.sync = true

email = ENV.fetch('CHATWOOT_ADMIN_EMAIL')
admin = User.find_by(email: email)
if admin.nil?
  admin = SuperAdmin.new(name: 'Admin', email: email, password: ENV.fetch('CHATWOOT_ADMIN_PASSWORD'), confirmed_at: Time.current)
  admin.skip_confirmation!
  admin.save!
end
admin.access_token.update!(token: ENV.fetch('CHATWOOT_API_TOKEN'))
Redis::Alfred.delete(Redis::Alfred::CHATWOOT_INSTALLATION_ONBOARDING)

bot = AgentBot.find_or_create_by!(name: 'Turnia', account_id: nil)
bot.update!(outgoing_url: ENV.fetch('AGENT_WEBHOOK_URL'), secret: ENV.fetch('CHATWOOT_WEBHOOK_SECRET'))
bot.access_token.update!(token: ENV.fetch('CHATWOOT_BOT_TOKEN'))

ENV.fetch('CHATWOOT_TENANTS').split(',').map(&:strip).each do |slug|
  account = Account.find_by(name: slug) || Account.create!(name: slug, locale: 'es')
  AccountUser.find_or_create_by!(account: account, user: admin) { |member| member.role = :administrator }

  team = account.teams.find_or_create_by!(name: 'recepción')
  team.team_members.find_or_create_by!(user: admin)

  # An API inbox to try the whole path without WhatsApp.
  if account.inboxes.none?
    account.inboxes.create!(name: 'Simulador', channel: Channel::Api.create!(account: account))
  end

  account.inboxes.reload.each do |inbox|
    inbox.inbox_members.find_or_create_by!(user: admin)
    link = AgentBotInbox.find_or_initialize_by(inbox: inbox)
    link.update!(agent_bot: bot, status: :active)
    puts "LINK #{slug} #{inbox.id} --account=#{account.id} --team=#{team.id}"
  end
end
