import type { AuthUser } from "./api";

type ProfileAvatarProps = {
  name: AuthUser["name"];
  avatarDataUrl?: string | null;
  className?: string;
};

export function profileInitials(name: string): string {
  return name.split(" ").filter(Boolean).map((part) => part[0]).slice(0, 2).join("").toUpperCase() || "U";
}

export default function ProfileAvatar({ name, avatarDataUrl, className = "" }: ProfileAvatarProps) {
  return <span className={`profile-avatar ${className}`.trim()}>{avatarDataUrl ? <img src={avatarDataUrl} alt={`Foto de ${name}`} /> : profileInitials(name)}</span>;
}
