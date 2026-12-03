import React from 'react'

function useExamTypeStatistic({total = 0, active = null, inactiveCount = 0}) {

  const statistics = [
    {
      title: "Total Jenis Ujian",
      value: total,
      icon: "menu_book",
    },
    {
      title: "Aktif",
      value: active?.name ?? '-',
      description: active ? `Kode ${active.code}` : "Belum ada jenis ujian aktif",
      icon: "check_circle",
    },
    {
      title: "Tidak Aktif",
      value: inactiveCount,
      icon: "history",
      color: "tertiary",
      iconBackground: "tertiary-container/30",
    },
  ]
  return statistics
}

export default useExamTypeStatistic